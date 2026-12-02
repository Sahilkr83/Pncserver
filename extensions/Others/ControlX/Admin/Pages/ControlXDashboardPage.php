<?php

namespace Paymenter\Extensions\Others\ControlX\Admin\Pages;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Paymenter\Extensions\Others\ControlX\Admin\Concerns\ManagesVps;
use Paymenter\Extensions\Others\ControlX\ControlX;
use Paymenter\Extensions\Others\ControlX\Models\AuditLog;
use Paymenter\Extensions\Others\ControlX\Models\MonitoredVps;
use Paymenter\Extensions\Others\ControlX\Models\VpsAccess;
use Filament\Notifications\Notification;

/** Admin sidebar page "ControlX": fleet overview. */
class ControlXDashboardPage extends Page implements HasActions
{
    use InteractsWithActions;
    use ManagesVps;

    protected static ?string $title = 'ControlX';

    protected static ?string $navigationLabel = 'ControlX';

    protected static ?string $slug = 'controlx';

    protected static ?int $navigationSort = 80;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-server-line';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'ri-server-fill';

    protected string $view = 'controlx::admin.dashboard';

    public static function canAccess(): bool
    {
        return ControlX::can('admin.controlx.view');
    }

    protected function getHeaderActions(): array
    {
        return [$this->addVpsAction()];
    }

    protected function resolveVps(array $arguments): MonitoredVps
    {
        return MonitoredVps::findOrFail((int) ($arguments['vps'] ?? 0));
    }

    /** @return Collection<int, MonitoredVps> */
    public function vpsList(): Collection
    {
        return MonitoredVps::orderBy('name')->get();
    }

    public function recentAudit(): Collection
    {
        return AuditLog::orderByDesc('id')->limit(10)->get();
    }

    /** Users who were given access, grouped by VPS id (shown on every server row). */
    public function accessByVps(): Collection
    {
        if (! ControlX::can('admin.controlx.access')) {
            return collect();
        }

        return VpsAccess::with('user')->orderBy('id')->get()->groupBy('vps_id');
    }

    public function removeAccess(int $id): void
    {
        $this->requirePermission('admin.controlx.access');
        $access = VpsAccess::with('vps')->find($id);
        if (! $access) {
            return;
        }
        AuditLog::record('access_revoked', $access->vps, ['user_id' => $access->user_id]);
        $access->delete();
        Notification::make()->success()->title('Access removed')->send();
    }
}
