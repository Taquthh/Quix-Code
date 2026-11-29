<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Dashboard;

use App\Enums\Currency;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Widget piutang Command Center (T2-11): umur tunggakan 0–7 / 8–30 / >30 hari per mata uang.
 * Dimuat lazy dengan skeleton, di-cache 60 detik, dan hanya untuk admin (staf tidak pernah melihat tagihan).
 */
class ReceivablesAging extends Component
{
    public function mount(): void
    {
        Gate::authorize('admin');
    }

    public function placeholder(): View
    {
        return view('livewire.admin.dashboard.receivables-aging-placeholder');
    }

    /** @return array<string, array<int, array{currency: string, count: int, amount: string}>> */
    private function aging(): array
    {
        return Cache::remember('admin.dashboard.invoice_aging', 60, function (): array {
            $totals = [
                '0_7' => [],
                '8_30' => [],
                'over_30' => [],
            ];

            Invoice::query()
                ->whereIn('status', [InvoiceStatus::Sent->value, InvoiceStatus::Unpaid->value])
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<=', now()->toDateString())
                ->select(['currency', 'amount', 'paid_amount', 'due_date'])
                ->cursor()
                ->each(function (Invoice $invoice) use (&$totals): void {
                    $due = $invoice->getAttribute('due_date');
                    $dueDate = $due instanceof CarbonInterface ? $due : Carbon::parse((string) $due);
                    $rawCurrency = $invoice->getAttribute('currency');
                    $currency = $rawCurrency instanceof Currency ? $rawCurrency->value : (string) $rawCurrency;
                    $daysOverdue = (int) $dueDate->copy()->startOfDay()->diffInDays(now()->startOfDay());
                    $bucket = $daysOverdue <= 7 ? '0_7' : ($daysOverdue <= 30 ? '8_30' : 'over_30');
                    $totals[$bucket][$currency] ??= ['count' => 0, 'amount' => 0];
                    $totals[$bucket][$currency]['count']++;
                    $totals[$bucket][$currency]['amount'] += max(0, $invoice->amount - $invoice->paid_amount);
                });

            foreach ($totals as $bucket => $currencies) {
                $totals[$bucket] = collect($currencies)->map(fn (array $row, string $currency) => [
                    'currency' => $currency,
                    'count' => $row['count'],
                    'amount' => Money::of($row['amount'], $currency)->format(),
                ])->values()->all();
            }

            return $totals;
        });
    }

    public function render(): View
    {
        Gate::authorize('admin');

        return view('livewire.admin.dashboard.receivables-aging', ['aging' => $this->aging()]);
    }
}
