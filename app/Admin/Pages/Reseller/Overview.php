<?php

namespace App\Admin\Pages\Reseller;

use App\ResellerCore\Account;
use App\ResellerCore\Activity;
use App\ResellerCore\Application;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Schema;

class Overview extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = 'Reseller Management';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-dashboard-line';

    protected static ?string $title = 'Overview';

    protected static ?string $slug = 'reseller/overview';

    protected static ?int $navigationSort = 1;

    protected string $view = 'admin.reseller.overview';

    public static function canAccess(): bool
    {
        return (auth()->user()?->hasPermission('admin.reseller.applications.view') ?? false)
            && Schema::hasTable('reseller_applications');
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $applications = Application::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $accounts = Account::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'groups' => [
                'Applications' => ['Total applications' => $applications->sum()] + $this->counts($applications, Application::STATUSES),
                'Resellers' => $this->counts($accounts, Account::STATUSES),
            ],
            'activity' => Activity::whereNotNull('application_id')->where('customer_visible', true)
                ->with('application:id,reference')->latest('id')->limit(12)->get(),
        ];
    }

    private function counts($counts, array $states): array
    {
        return collect($states)->mapWithKeys(fn ($status) => [__('reseller.status.' . $status) => $counts->get($status, 0)])->all();
    }
}
