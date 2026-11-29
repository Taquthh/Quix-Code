<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Invoice;
use App\Services\InvoicePdfService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Membuat PDF invoice di antrean "pdf" dan menyimpannya di disk privat (T2-06). */
class GenerateInvoicePdf implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public string $invoiceId, public bool $force = false)
    {
        $this->onQueue('pdf');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(InvoicePdfService $pdf): void
    {
        $invoice = Invoice::query()->find($this->invoiceId);

        if ($invoice === null) {
            return;
        }

        $pdf->ensure($invoice, $this->force);
    }
}
