<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Leads;

use App\Enums\ProjectStatus;
use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Prospek & Quotation: proyek yang masih dalam tahap intake dan negosiasi. Hanya admin. */
#[Layout('layouts::admin')]
class Index extends Component
{
    use WithPagination;

    /** Status yang dianggap prospek (sebelum harga disepakati). */
    public const PIPELINE = [ProjectStatus::Lead, ProjectStatus::Quoted, ProjectStatus::Negotiating];

    /** Jumlah kartu maksimum per kolom di tampilan pipeline; sisanya lewat tampilan daftar. */
    public const BOARD_LIMIT = 25;

    #[Url(except: '')]
    public string $status = '';

    /** Tampilan: list (tabel berfilter) atau board (pipeline per status). */
    #[Url(as: 'view', except: 'list')]
    public string $display = 'list';

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function mount(): void
    {
        Gate::authorize('admin');
    }

    public function setDisplay(string $display): void
    {
        Gate::authorize('admin');

        $this->display = $display === 'board' ? 'board' : 'list';
        $this->resetPage();
    }

    /**
     * Pipeline per status (T2-10): satu query hitung + satu query kartu per kolom (tetap, tanpa N+1).
     * Hanya baca: perpindahan status tetap lewat state machine di halaman negosiasi proyek.
     *
     * @return list<array{status: ProjectStatus, total: int, leads: Collection<int, Project>}>
     */
    private function board(int $adminId): array
    {
        $totals = Project::query()
            ->whereIn('projects.status', array_map(fn (ProjectStatus $s) => $s->value, self::PIPELINE))
            ->selectRaw('projects.status, count(*) as total')
            ->groupBy('projects.status')
            ->pluck('total', 'status');

        return array_map(fn (ProjectStatus $column): array => [
            'status' => $column,
            'total' => (int) ($totals[$column->value] ?? 0),
            'leads' => Project::query()
                ->where('projects.status', $column->value)
                ->with(['client:id,name', 'latestQuotation'])
                ->withCount(['orderChats as unread_chats_count' => fn ($q) => $q->whereNull('read_at')->where('sender_id', '!=', $adminId)])
                ->orderByDesc('projects.created_at')
                ->orderByDesc('projects.id')
                ->limit(self::BOARD_LIMIT)
                ->get(),
        ], self::PIPELINE);
    }

    /**
     * Ringkasan sumber lead terbaik (T6-07): jumlah proyek per utm_source + utm_campaign.
     *
     * @return list<array{source: string, campaign: string, count: int}>
     */
    private function utmSummary(): array
    {
        $groups = [];

        Project::query()
            ->where('lead_source', 'website')
            ->select(['id', 'utm'])
            ->latest('created_at')
            ->limit(2000)
            ->get()
            ->each(function (Project $project) use (&$groups): void {
                $utm = (array) $project->utm;
                $source = (string) ($utm['utm_source'] ?? '');
                $campaign = (string) ($utm['utm_campaign'] ?? '');
                $key = $source.'|'.$campaign;
                $groups[$key] ??= ['source' => $source, 'campaign' => $campaign, 'count' => 0];
                $groups[$key]['count']++;
            });

        $rows = array_values($groups);
        usort($rows, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        return array_slice($rows, 0, 5);
    }

    public function render(): View
    {
        Gate::authorize('admin');
        $adminId = auth()->id();
        $status = ProjectStatus::tryFrom($this->status);

        $display = $this->display === 'board' ? 'board' : 'list';
        $leads = null;
        $board = null;

        if ($display === 'board') {
            $board = $this->board((int) $adminId);
        } else {
            $leads = Project::query()
                ->whereIn('projects.status', array_map(fn (ProjectStatus $s) => $s->value, self::PIPELINE))
                ->when(in_array($status, self::PIPELINE, true), fn ($query) => $query->where('projects.status', $status->value))
                ->with(['client:id,name', 'latestQuotation'])
                ->withCount(['orderChats as unread_chats_count' => fn ($q) => $q->whereNull('read_at')->where('sender_id', '!=', $adminId)])
                ->orderByDesc('projects.created_at')
                ->orderByDesc('projects.id')
                ->paginate(10);
        }

        return view('livewire.admin.leads.index', [
            'display' => $display,
            'leads' => $leads,
            'board' => $board,
            'utmSummary' => $this->utmSummary(),
            'statuses' => self::PIPELINE,
        ])->title(__('quotations.leads.title'));
    }
}
