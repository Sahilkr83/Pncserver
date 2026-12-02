<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\ServerResource\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\ServerResource;
use Paymenter\Extensions\Servers\ProxmoxVE\Services\OrphanService;

class ListServers extends ListRecords
{
    protected static string $resource = ServerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('discoverOrphans')
                ->label('Discover orphans')
                ->icon('heroicon-o-magnifying-glass')
                ->authorize('create')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Discover orphan VMs')
                ->modalDescription('Scan every active cluster for QEMU VMs that are not tracked in this extension and import them as orphan servers.')
                ->modalSubmitActionLabel('Scan now')
                ->action(function () {
                    $result = (new OrphanService)->discover();

                    $body = $result['imported'] . ' imported, ' . $result['skipped'] . ' skipped';
                    if ($result['errors'] !== []) {
                        $body .= '. Errors: ' . implode('; ', array_slice($result['errors'], 0, 3)) . (count($result['errors']) > 3 ? '…' : '');
                    }

                    Notification::make()
                        ->title('Orphan discovery complete')
                        ->body($body)
                        ->success()
                        ->send();
                }),
        ];
    }

    public function getTabs(): array
    {
        return [
            'assigned' => Tab::make('Assigned')
                ->icon('heroicon-o-user')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('service_id')->where('status', '!=', 'orphan')),
            'orphan' => Tab::make('Orphan')
                ->icon('heroicon-o-question-mark-circle')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNull('service_id')->orWhere('status', 'orphan')),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'assigned';
    }
}
