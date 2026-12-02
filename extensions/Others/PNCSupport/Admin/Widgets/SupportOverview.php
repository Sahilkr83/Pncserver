<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Widgets;

use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Paymenter\Extensions\Others\PNCSupport\Models\TicketMeta;
use Paymenter\Extensions\Others\PNCSupport\Services\Access;

/**
 * Counts respect the staff member's department scope.
 */
class SupportOverview extends BaseWidget
{
    protected ?string $pollingInterval = '30s';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return Access::can(auth()->user(), 'tickets.view');
    }

    protected function getStats(): array
    {
        $scoped = fn () => Access::scope(TicketMeta::query(), auth()->user());
        $behavior = fn (array $b) => $scoped()->whereHas('status', fn ($q) => $q->whereIn('behavior', $b))->count();

        $overdue = $scoped()->with('status')
            ->whereHas('status', fn ($q) => $q->whereNotIn('behavior', ['resolved', 'closed', 'on_hold']))
            ->where(fn ($w) => $w->whereNotNull('sla_first_due_at')->orWhereNotNull('sla_resolution_due_at'))
            ->limit(2000)->get()->filter(fn (TicketMeta $m) => $m->isOverdue())->count();

        return [
            Stat::make('Total', $scoped()->count()),
            Stat::make('Open', $behavior(['open']))->color('info'),
            Stat::make('In progress', $scoped()->whereHas('status', fn ($q) => $q->where('key', 'in_progress'))->count())->color('info'),
            Stat::make('Waiting for customer', $behavior(['waiting_customer']))->color('warning'),
            Stat::make('Waiting for staff', $behavior(['waiting_staff']))->color('warning'),
            Stat::make('Overdue', $overdue)->color($overdue ? 'danger' : 'gray'),
            Stat::make('Resolved', $behavior(['resolved']))->color('success'),
        ];
    }
}
