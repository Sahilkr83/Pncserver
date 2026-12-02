<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\BandwidthResource\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\View as ViewComponent;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\VirtPanel\Models\Cluster;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\BandwidthResource;
use Paymenter\Extensions\Servers\VirtPanel\Models\Server;
use Paymenter\Extensions\Servers\VirtPanel\Services\TrafficPlanService;
use Paymenter\Extensions\Servers\VirtPanel\Services\TrafficService;

class ListBandwidth extends ListRecords
{
    protected static string $resource = BandwidthResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All')->icon('heroicon-o-arrows-right-left'),
            'restricted' => Tab::make('Restricted')
                ->icon('heroicon-o-exclamation-triangle')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('traffic_state', TrafficService::RESTRICTED_STATES)),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'all';
    }

    /** Up to 5 bandwidth plans the customer can request from the server's Traffic page. */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('bandwidthPlans')
                ->label('Bandwidth plans')
                ->icon('heroicon-o-banknotes')
                ->color('gray')
                ->authorize('update')
                ->modalHeading('Bandwidth plans')
                ->modalDescription('Customers see these plans under "Request more bandwidth / traffic". An approved plan adds its GB to the server for every month. Leave a plan empty (name or GB) to hide it. Price is optional.')
                ->modalSubmitActionLabel('Save plans')
                ->modalWidth('3xl')
                ->fillForm(function () {
                    $data = ['auto_approve' => TrafficPlanService::autoApprove()];

                    foreach (TrafficPlanService::slots() as $i => $slot) {
                        $n = $i + 1;
                        $data["plan{$n}_name"] = $slot['name'];
                        $data["plan{$n}_gb"] = $slot['gb'] ?: null;
                        $data["plan{$n}_currency"] = $slot['currency'];
                        $data["plan{$n}_price"] = $slot['price'] !== '' ? $slot['price'] : null;
                    }

                    return $data;
                })
                ->schema(function () {
                    $sections = [];

                    for ($n = 1; $n <= TrafficPlanService::SLOTS; $n++) {
                        $sections[] = Section::make('Plan ' . $n)
                            ->columns(3)
                            ->compact()
                            ->schema([
                                TextInput::make("plan{$n}_name")
                                    ->label('Name')
                                    ->placeholder('e.g. +200 GB')
                                    ->maxLength(60),
                                TextInput::make("plan{$n}_gb")
                                    ->label('Bandwidth (GB / month)')
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(1000000),
                                Group::make([
                                    Select::make("plan{$n}_currency")
                                        ->label('Currency')
                                        ->options(TrafficPlanService::currencyOptions())
                                        ->default(TrafficPlanService::DEFAULT_CURRENCY)
                                        ->native(false)
                                        ->selectablePlaceholder(false)
                                        ->columnSpan(1),
                                    TextInput::make("plan{$n}_price")
                                        ->label('Price (per month)')
                                        ->placeholder('e.g. 199')
                                        ->numeric()
                                        ->minValue(0)
                                        ->maxValue(100000000)
                                        ->columnSpan(2),
                                ])->columns(3),
                            ]);
                    }

                    $sections[] = Toggle::make('auto_approve')
                        ->label('Approve requests automatically')
                        ->helperText('Off (recommended): a request waits in VirtPanel -> Bandwidth requests until you approve it, so you can check the payment first. On: the GB is added the moment the customer picks the plan.');

                    return $sections;
                })
                ->action(function (array $data) {
                    $slots = [];

                    for ($n = 1; $n <= TrafficPlanService::SLOTS; $n++) {
                        $slots[] = [
                            'name' => $data["plan{$n}_name"] ?? '',
                            'gb' => $data["plan{$n}_gb"] ?? 0,
                            'price' => $data["plan{$n}_price"] ?? '',
                            'currency' => $data["plan{$n}_currency"] ?? TrafficPlanService::DEFAULT_CURRENCY,
                        ];
                    }

                    TrafficPlanService::save($slots, (bool) ($data['auto_approve'] ?? false));

                    Notification::make()
                        ->title(count(TrafficPlanService::plans()) . ' bandwidth plan(s) saved')
                        ->success()
                        ->send();
                }),
        ];
    }

    /** Cluster totals strip above the tabs. */
    public function getTabsContentComponent(): Component
    {
        return Group::make([
            ViewComponent::make('virtpanel::admin.bandwidth-summary'),
            parent::getTabsContentComponent(),
        ]);
    }

    /**
     * Bandwidth per cluster for the current cycle: servers, traffic in / out, what is counted against
     * the limits, the sum of the limits and how much of it is used. Cached for a minute.
     *
     * @return array{total: array, clusters: array<int, array>, mode: string}
     */
    public function clusterTotals(): array
    {
        try {
            return Cache::remember('virtpanel:bandwidth-summary', 60, function () {
                $ts = new TrafficService;
                $rows = [];

                $servers = Server::query()
                    ->whereNotNull('service_id')
                    ->where('status', '!=', 'orphan')
                    ->with(['service.product.settings'])
                    ->get();

                foreach ($servers as $server) {
                    $cid = (int) $server->cluster_id;
                    $rows[$cid] ??= ['servers' => 0, 'in' => 0, 'out' => 0, 'used' => 0, 'limit' => 0, 'unlimited' => 0, 'restricted' => 0, 'extra' => 0];

                    $limit = $ts->limitGb($server, $server->effectiveSettings());

                    $rows[$cid]['servers']++;
                    $rows[$cid]['in'] += (int) $server->traffic_in_bytes;
                    $rows[$cid]['out'] += (int) $server->traffic_out_bytes;
                    $rows[$cid]['used'] += $ts->used($server);
                    $rows[$cid]['extra'] += $limit > 0 ? (int) $server->traffic_extra_gb : 0;
                    $limit > 0 ? $rows[$cid]['limit'] += $limit : $rows[$cid]['unlimited']++;

                    if (in_array($server->traffic_state, TrafficService::RESTRICTED_STATES, true)) {
                        $rows[$cid]['restricted']++;
                    }
                }

                $names = Cluster::query()->pluck('name', 'id');
                $clusters = [];
                $total = ['servers' => 0, 'in' => 0, 'out' => 0, 'used' => 0, 'limit' => 0, 'unlimited' => 0, 'restricted' => 0, 'extra' => 0];

                foreach ($rows as $cid => $row) {
                    $row['name'] = (string) ($names[$cid] ?? ('Cluster #' . $cid));
                    $clusters[] = $row;

                    foreach ($total as $key => $_) {
                        $total[$key] += $row[$key];
                    }
                }

                usort($clusters, fn ($a, $b) => $b['used'] <=> $a['used']);

                return ['total' => $total, 'clusters' => $clusters, 'mode' => $ts->mode()];
            });
        } catch (\Throwable $e) {
            report($e);

            return ['total' => [], 'clusters' => [], 'mode' => 'out'];
        }
    }

    /** The server the currently mounted box button was opened for. */
    protected function mountedServer(?array $arguments = null): Server
    {
        if ($arguments === null || !isset($arguments['id'])) {
            try {
                $arguments = $this->getMountedAction()?->getArguments() ?? [];
            } catch (\Throwable) {
                $arguments = [];
            }

            if (!isset($arguments['id'])) {
                $last = is_array($this->mountedActions ?? null) ? end($this->mountedActions) : null;
                $arguments = is_array($last) ? ($last['arguments'] ?? []) : [];
            }
        }

        return Server::with(['service.user', 'service.product.settings', 'cluster'])->find((int) ($arguments['id'] ?? 0)) ?? new Server;
    }

    /** Extra bandwidth (bought by the customer) on top of the normal limit; edit it any time, 0 removes it. */
    public function serverExtraBandwidthAction(): Action
    {
        return Action::make('serverExtraBandwidth')
            ->authorize('update')
            ->modalHeading(fn () => 'Extra bandwidth for ' . $this->mountedServer()->hostname)
            ->modalDescription('Added on top of the normal monthly limit. This is the total extra for this server (edit it to change, 0 removes it). A server stopped or slowed for reaching its limit is released right away when the new limit is above its usage.')
            ->modalSubmitActionLabel('Save extra bandwidth')
            ->fillForm(fn () => [
                'extra_gb' => (int) $this->mountedServer()->traffic_extra_gb,
                'permanent' => (bool) $this->mountedServer()->traffic_extra_permanent,
            ])
            ->schema([
                TextInput::make('extra_gb')
                    ->label('Extra bandwidth (GB)')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(1000000)
                    ->required(),
                Toggle::make('permanent')
                    ->label('Keep it every month')
                    ->helperText('Off = only for the current cycle: it goes back to 0 when the traffic resets.'),
            ])
            ->action(function (array $data) {
                $server = $this->mountedServer();

                if (!$server->exists) {
                    Notification::make()->title('This server no longer exists')->warning()->send();

                    return;
                }

                $server->update([
                    'traffic_extra_gb' => max(0, (int) ($data['extra_gb'] ?? 0)),
                    'traffic_extra_permanent' => (bool) ($data['permanent'] ?? false),
                ]);

                try {
                    $fresh = $server->fresh();
                    (new TrafficService)->enforce($fresh, $fresh->effectiveSettings());
                } catch (\Throwable $e) {
                    report($e);
                }

                Cache::forget('virtpanel:bandwidth-summary');

                Notification::make()
                    ->title((int) ($data['extra_gb'] ?? 0) > 0 ? 'Extra bandwidth: ' . (int) $data['extra_gb'] . ' GB' : 'Extra bandwidth removed')
                    ->success()
                    ->send();
            });
    }

    /** Bandwidth tab: custom monthly limit for one server (empty = back to the plan's limit, 0 = unlimited). */
    public function serverSetLimitAction(): Action
    {
        return Action::make('serverSetLimit')
            ->authorize('update')
            ->modalHeading(fn () => 'Traffic limit for ' . $this->mountedServer()->hostname)
            ->modalDescription('Overrides the plan limit for this server only. Leave empty to use the plan / default limit again, 0 = unlimited.')
            ->modalSubmitActionLabel('Save limit')
            ->fillForm(fn () => ['limit_gb' => $this->mountedServer()->traffic_limit_override_gb])
            ->schema([
                TextInput::make('limit_gb')
                    ->label('Monthly limit (GB)')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(1000000)
                    ->nullable(),
            ])
            ->action(function (array $data) {
                $server = $this->mountedServer();

                if (!$server->exists) {
                    Notification::make()->title('This server no longer exists')->warning()->send();

                    return;
                }

                $limit = ($data['limit_gb'] ?? null) === null || $data['limit_gb'] === '' ? null : (int) $data['limit_gb'];
                $server->update(['traffic_limit_override_gb' => $limit]);

                try {
                    (new TrafficService)->enforce($server->fresh(), $server->fresh()->effectiveSettings());
                } catch (\Throwable $e) {
                    report($e);
                }

                Notification::make()
                    ->title($limit === null ? 'Back to the plan limit' : ($limit === 0 ? 'Traffic is now unlimited' : 'Limit set to ' . $limit . ' GB'))
                    ->success()
                    ->send();
            });
    }

    /** Bandwidth tab: zero this cycle's counters (and lift any throttle / suspension). */
    public function serverResetTrafficAction(): Action
    {
        return Action::make('serverResetTraffic')
            ->authorize('update')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Reset the traffic of ' . $this->mountedServer()->hostname . '?')
            ->modalDescription('The usage counters of this cycle go back to 0 and a speed limit or traffic suspension is lifted.')
            ->modalSubmitActionLabel('Reset usage')
            ->action(function () {
                $server = $this->mountedServer();

                if (!$server->exists) {
                    return;
                }

                (new TrafficService)->reset($server);
                Notification::make()->title('Traffic reset')->success()->send();
            });
    }

    /** Bandwidth tab: lift the speed limit / traffic suspension but keep the counters. */
    public function serverLiftRestrictionAction(): Action
    {
        return Action::make('serverLiftRestriction')
            ->authorize('update')
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Lift the restriction on ' . $this->mountedServer()->hostname . '?')
            ->modalDescription('Normal speed (or power) is restored now. The usage counters stay as they are, so it can be limited again if it is still over the limit.')
            ->modalSubmitActionLabel('Lift restriction')
            ->action(function () {
                $server = $this->mountedServer();

                if (!$server->exists) {
                    return;
                }

                (new TrafficService)->restore($server, 'lifted by an administrator');
                Notification::make()->title('Restriction lifted')->success()->send();
            });
    }
}
