<?php

namespace Paymenter\Extensions\Others\ControlX\Admin\Concerns;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Paymenter\Extensions\Others\ControlX\ControlX;
use Paymenter\Extensions\Others\ControlX\Models\AuditLog;
use Paymenter\Extensions\Others\ControlX\Models\MonitoredVps;
use Paymenter\Extensions\Others\ControlX\Services\CommandService;
use Paymenter\Extensions\Others\ControlX\Services\InstallerService;
use Paymenter\Extensions\Others\ControlX\Services\PairingService;

/**
 * Admin actions shared by the dashboard and the detail page.
 * Every action re-checks the permission on the server: Livewire actions can be called directly,
 * so hiding a button is never the only protection.
 */
trait ManagesVps
{
    /** Install command that was just generated; shown once, never stored in plain text. */
    public ?array $issued = null;

    /** Pages tell the trait which VPS an action is about. */
    abstract protected function resolveVps(array $arguments): MonitoredVps;

    protected function afterVpsRemoved(): void
    {
    }

    public function dismissIssued(): void
    {
        $this->issued = null;
    }

    protected function requirePermission(string $ability): void
    {
        abort_unless(ControlX::can($ability), 403);
    }

    protected function issueInstallCommand(MonitoredVps $vps): void
    {
        try {
            $token = app(PairingService::class)->issue($vps, auth()->user());
            $command = app(InstallerService::class)->installCommand($token);
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->danger()->title('Could not generate the install command')->body($e->getMessage())->persistent()->send();

            return;
        }

        $this->issued = [
            'vps_id' => $vps->id,
            'name' => $vps->name,
            'command' => $command,
            'expires_at' => $vps->pairing_expires_at->timezone(config('app.timezone'))->format('d M Y H:i'),
        ];
    }

    public function addVpsAction(): Action
    {
        return Action::make('addVps')
            ->label('Add VPS')
            ->icon('ri-add-line')
            ->visible(fn () => ControlX::can('admin.controlx.manage'))
            ->modalHeading('Add a VPS')
            ->modalDescription('Give it a name. You will get a one-time command to run on the server.')
            ->modalSubmitActionLabel('Create & generate command')
            ->schema([
                TextInput::make('name')->label('Display name')->required()->maxLength(100)->placeholder('e.g. Delhi VPS 01'),
            ])
            ->action(function (array $data) {
                $this->requirePermission('admin.controlx.manage');
                $vps = MonitoredVps::create([
                    'name' => trim($data['name']),
                    'status' => MonitoredVps::STATUS_PENDING,
                    'created_by' => auth()->id(),
                ]);
                AuditLog::record('vps_added', $vps);
                $this->issueInstallCommand($vps);
            });
    }

    public function generateCommandAction(): Action
    {
        return Action::make('generateCommand')
            ->label('Install command')
            ->icon('ri-terminal-box-line')
            ->link()
            ->color('primary')
            ->visible(fn () => ControlX::can('admin.controlx.manage'))
            ->requiresConfirmation()
            ->modalHeading('Generate installation command')
            ->modalDescription('A new one-time command is created. It expires soon and works once. An earlier unused command stops working.')
            ->modalSubmitActionLabel('Generate')
            ->action(function (array $arguments) {
                $this->requirePermission('admin.controlx.manage');
                $this->issueInstallCommand($this->resolveVps($arguments));
            });
    }

    public function renameAction(): Action
    {
        return Action::make('rename')
            ->label('Rename')
            ->icon('ri-pencil-line')
            ->link()
            ->color('gray')
            ->visible(fn () => ControlX::can('admin.controlx.manage'))
            ->modalHeading('Rename VPS')
            ->fillForm(fn (array $arguments) => ['name' => $this->resolveVps($arguments)->name])
            ->schema([
                TextInput::make('name')->label('Display name')->required()->maxLength(100),
            ])
            ->action(function (array $data, array $arguments) {
                $this->requirePermission('admin.controlx.manage');
                $vps = $this->resolveVps($arguments);
                $old = $vps->name;
                $vps->update(['name' => trim($data['name'])]);
                AuditLog::record('vps_renamed', $vps, ['from' => $old, 'to' => $vps->name]);
                Notification::make()->success()->title('VPS renamed')->send();
            });
    }

    /** "Disconnect": revokes the agent credential. The VPS keeps running; only monitoring stops. */
    public function revokeAction(): Action
    {
        return Action::make('revoke')
            ->label('Disconnect')
            ->icon('ri-link-unlink')
            ->link()
            ->color('warning')
            ->visible(fn () => ControlX::can('admin.controlx.manage'))
            ->requiresConfirmation()
            ->modalHeading('Disconnect this VPS?')
            ->modalDescription('The agent loses access immediately: it stops sending data and cannot receive restart requests. The server itself is not touched and keeps running. A VPS stays connected until you do this; an expired install command never disconnects it. To connect it again, generate a new install command.')
            ->modalSubmitActionLabel('Disconnect')
            ->action(function (array $arguments) {
                $this->requirePermission('admin.controlx.manage');
                $vps = $this->resolveVps($arguments);
                app(PairingService::class)->revoke($vps, auth()->user());
                Notification::make()->success()->title('VPS disconnected')->body('To remove the agent software from the server, run: sudo /opt/controlx-agent/uninstall.sh')->send();
            });
    }

    public function removeAction(): Action
    {
        return Action::make('remove')
            ->label('Remove')
            ->icon('ri-delete-bin-line')
            ->link()
            ->color('danger')
            ->visible(fn () => ControlX::can('admin.controlx.manage'))
            ->requiresConfirmation()
            ->modalHeading('Remove this VPS from ControlX?')
            ->modalDescription('The registration and all stored metrics for it are deleted. The agent stops working; uninstall it on the server with the uninstall script.')
            ->modalSubmitActionLabel('Remove')
            ->action(function (array $arguments) {
                $this->requirePermission('admin.controlx.manage');
                $vps = $this->resolveVps($arguments);
                AuditLog::record('vps_removed', $vps, ['hostname' => $vps->hostname]);
                $vps->delete(); // metrics and commands go with it (cascade)
                Notification::make()->success()->title('VPS removed')->send();
                $this->afterVpsRemoved();
            });
    }

    public function restartAction(): Action
    {
        return Action::make('restart')
            ->label('Restart VPS')
            ->icon('ri-restart-line')
            ->color('danger')
            ->visible(fn () => ControlX::can('admin.controlx.restart'))
            ->requiresConfirmation()
            ->modalHeading('Restart this VPS?')
            ->modalDescription('The server will reboot and all running services will be interrupted for a short time. Do you want to continue?')
            ->modalSubmitActionLabel('Yes, restart now')
            ->action(function (array $arguments) {
                $this->requirePermission('admin.controlx.restart');
                $vps = $this->resolveVps($arguments);
                try {
                    app(CommandService::class)->requestReboot($vps, auth()->user(), request()->ip());
                } catch (\RuntimeException $e) {
                    Notification::make()->danger()->title('Restart not started')->body($e->getMessage())->send();

                    return;
                }
                Notification::make()->success()->title('Restart requested')->body('The VPS will pick it up within a few seconds.')->send();
            });
    }
}
