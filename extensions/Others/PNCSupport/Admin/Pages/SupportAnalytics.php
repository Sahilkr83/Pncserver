<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Pages;

use Carbon\Carbon;
use Filament\Pages\Page;
use Paymenter\Extensions\Others\PNCSupport\Models\Department;
use Paymenter\Extensions\Others\PNCSupport\Services\Access;
use Paymenter\Extensions\Others\PNCSupport\Services\Analytics;
use Paymenter\Extensions\Others\PNCSupport\Services\Schema;

class SupportAnalytics extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = 'PNC Support';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-bar-chart-2-line';

    protected static ?string $navigationLabel = 'Analytics';

    protected static ?int $navigationSort = 15;

    protected static ?string $title = 'Support analytics';

    protected static ?string $slug = 'pnc-support-analytics';

    protected string $view = 'pncsupport::admin.analytics';

    public string $from = '';

    public string $until = '';

    public $department = '';

    public static function canAccess(): bool
    {
        return Access::can(auth()->user(), 'analytics.view');
    }

    public function mount(): void
    {
        $this->from = now()->subDays(29)->toDateString();
        $this->until = now()->toDateString();
    }

    public function pncData(): array
    {
        if (!Schema::ready()) {
            return ['ready' => false];
        }

        try {
            $from = Carbon::parse($this->from)->startOfDay();
            $until = Carbon::parse($this->until)->endOfDay();
        } catch (\Throwable $e) {
            $from = now()->subDays(29)->startOfDay();
            $until = now()->endOfDay();
        }

        if ($from->gt($until)) {
            [$from, $until] = [$until->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $allowed = Access::departmentIds(auth()->user());
        $departmentId = filled($this->department) ? (int) $this->department : null;
        if ($departmentId && $allowed !== null && !in_array($departmentId, $allowed, true)) {
            $departmentId = null;
        }

        return [
            'ready' => true,
            'stats' => Analytics::compute($from, $until, $departmentId, $allowed),
            'departments' => Department::whereIn('id', $allowed ?? Department::pluck('id'))->orderBy('name')->get(),
        ];
    }
}
