<?php

namespace Paymenter\Extensions\Servers\ProxTree\Admin\Pages;

use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\WithPagination;
use Paymenter\Extensions\Servers\ProxTree\Services\IpImport;
use Paymenter\Extensions\Servers\ProxTree\Services\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Read-only view of the audit trail and the grouped API error list.
 * There are no edit/delete actions anywhere in this page.
 */
class ProxTreeAuditLog extends Page
{
    use WithPagination;

    protected static string|\UnitEnum|null $navigationGroup = 'ProxTree';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-file-list-3-line';

    protected static ?string $navigationLabel = 'Audit & Errors';

    protected static ?int $navigationSort = 8;

    protected static ?string $title = 'ProxTree Audit & Errors';

    protected string $view = 'proxtree::admin.audit';

    public string $search = '';

    public string $outcome = 'all';

    public ?string $from = null;

    public ?string $to = null;

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasPermission('admin.proxtree.view');
    }

    public function updating($name): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function ready(): bool
    {
        return Schema::ready();
    }

    #[Computed]
    public function logs()
    {
        if (!Schema::ready()) {
            return null;
        }

        try {
            return $this->query()->paginate(25);
        } catch (Throwable $e) {
            return null;
        }
    }

    private function query()
    {
        {
            $q = DB::table('proxtree_audit_logs')->orderByDesc('id');

            if (in_array($this->outcome, ['success', 'failed', 'denied'], true)) {
                $q->where('outcome', $this->outcome);
            }
            if ($this->from && strtotime($this->from)) {
                $q->where('created_at', '>=', date('Y-m-d 00:00:00', strtotime($this->from)));
            }
            if ($this->to && strtotime($this->to)) {
                $q->where('created_at', '<=', date('Y-m-d 23:59:59', strtotime($this->to)));
            }
            if (($needle = trim($this->search)) !== '') {
                $like = '%' . addcslashes($needle, '%_\\') . '%';
                $q->where(fn ($w) => $w->where('action', 'like', $like)->orWhere('target_id', 'like', $like)->orWhere('target_type', 'like', $like));
            }

            return $q;
        }
    }

    /**
     * CSV of the currently filtered log (max 5000 rows). Same permission as
     * viewing the page; cells that could be read as spreadsheet formulas are defused.
     */
    public function export(): StreamedResponse
    {
        abort_unless(static::canAccess() && Schema::ready(), 404);

        $rows = $this->query()->limit(5000)->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'time', 'admin_id', 'action', 'target_type', 'target_id', 'outcome', 'metadata']);
            foreach ($rows as $r) {
                fputcsv($out, array_map([IpImport::class, 'csvSafe'], [
                    (string) $r->id, (string) $r->created_at, (string) ($r->user_id ?? ''), (string) $r->action,
                    (string) ($r->target_type ?? ''), (string) ($r->target_id ?? ''), (string) $r->outcome, (string) ($r->metadata ?? ''),
                ]));
            }
            fclose($out);
        }, 'proxtree-audit-log.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    #[Computed]
    public function errors(): array
    {
        if (!Schema::ready()) {
            return [];
        }

        try {
            return DB::table('proxtree_api_errors')->orderByDesc('last_seen_at')->limit(50)->get()->all();
        } catch (Throwable $e) {
            return [];
        }
    }
}
