<?php

namespace Paymenter\Extensions\Others\ControlX\Admin\Pages;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\ControlX\Admin\Concerns\ManagesVps;
use Paymenter\Extensions\Others\ControlX\ControlX;
use Paymenter\Extensions\Others\ControlX\Models\AuditLog;
use Paymenter\Extensions\Others\ControlX\Models\MonitoredVps;
use Paymenter\Extensions\Others\ControlX\Models\VpsAccess;
use Paymenter\Extensions\Others\ControlX\Models\VpsCommand;
use Paymenter\Extensions\Others\ControlX\Services\CommandService;

/** Detail page of one VPS (opened as /admin/controlx-vps?vps=ID). Not shown in the sidebar. */
class ViewVpsPage extends Page implements HasActions
{
    use InteractsWithActions;
    use ManagesVps;

    protected static ?string $slug = 'controlx-vps';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'controlx::admin.vps';

    #[Locked]
    public int $vpsId = 0;

    public static function canAccess(): bool
    {
        return ControlX::can('admin.controlx.view');
    }

    public function mount(): void
    {
        $this->vpsId = (int) request()->query('vps', 0);
        MonitoredVps::findOrFail($this->vpsId);
    }

    public function getTitle(): string
    {
        return $this->record()->name;
    }

    public function record(): MonitoredVps
    {
        return MonitoredVps::findOrFail($this->vpsId);
    }

    protected function resolveVps(array $arguments): MonitoredVps
    {
        // The detail page always acts on its own (locked) VPS, never on client-supplied ids.
        return $this->record();
    }

    protected function afterVpsRemoved(): void
    {
        $this->redirect(ControlXDashboardPage::getUrl());
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->restartAction(),
            $this->passwordAction(),
            $this->grantAccessAction(),
            $this->generateCommandAction(),
            $this->renameAction(),
            $this->revokeAction(),
            $this->removeAction(),
        ];
    }

    /** @return Collection<int, VpsCommand> */
    public function commandHistory(): Collection
    {
        app(CommandService::class)->expireStale($this->vpsId);

        return VpsCommand::where('vps_id', $this->vpsId)->orderByDesc('id')->limit(10)->get();
    }

    public function auditLog(): Collection
    {
        return AuditLog::where('vps_id', $this->vpsId)->orderByDesc('id')->limit(15)->get();
    }

    /** @return Collection<int, VpsAccess> */
    public function accessList(): Collection
    {
        return VpsAccess::with('user')->where('vps_id', $this->vpsId)->orderBy('id')->get();
    }

    public function revokeAccess(int $id): void
    {
        $this->requirePermission('admin.controlx.access');
        $access = VpsAccess::where('vps_id', $this->vpsId)->whereKey($id)->first();
        if (! $access) {
            return;
        }
        AuditLog::record('access_revoked', $this->record(), ['user_id' => $access->user_id]);
        $access->delete();
        Notification::make()->success()->title('Access removed')->send();
    }

    public function passwordAction(): Action
    {
        return Action::make('changePassword')
            ->label('Change password')
            ->icon('ri-key-2-line')
            ->color('warning')
            ->visible(fn () => ControlX::can('admin.controlx.password'))
            ->modalHeading('Change the password of this VPS')
            ->modalDescription('Sets a new password for one login user on the server (usually root). The agent applies it within a few seconds. The password is stored encrypted only until the agent has picked it up.')
            ->modalSubmitActionLabel('Change password')
            ->schema([
                TextInput::make('username')->label('Server user')->default('root')->required()->maxLength(32)
                    ->regex('/^[a-z_][a-z0-9_-]{0,31}$/')->helperText('An existing login user on the VPS.'),
                TextInput::make('password')->label('New password')->password()->revealable()->required()->minLength(8)->maxLength(128),
                TextInput::make('password_confirmation')->label('Repeat the new password')->password()->revealable()->required(),
            ])
            ->action(function (array $data) {
                $this->requirePermission('admin.controlx.password');
                if (($data['password'] ?? '') !== ($data['password_confirmation'] ?? null)) {
                    Notification::make()->danger()->title('The two passwords do not match')->send();

                    return;
                }
                try {
                    app(CommandService::class)->requestPassword($this->record(), auth()->user(), (string) $data['username'], (string) $data['password'], request()->ip());
                } catch (\RuntimeException $e) {
                    Notification::make()->danger()->title('Password not changed')->body($e->getMessage())->send();

                    return;
                }
                Notification::make()->success()->title('Password change requested')->body('See the command history below for the result.')->send();
            });
    }

    public function grantAccessAction(): Action
    {
        return Action::make('grantAccess')
            ->label('Give access')
            ->icon('ri-user-add-line')
            ->color('gray')
            ->visible(fn () => ControlX::can('admin.controlx.access'))
            ->modalHeading('Give a user access to this VPS')
            ->modalDescription('The user sees this VPS (live usage, graphs, IP, uptime) at /controlx/my after logging in. Choose what else they may do.')
            ->modalSubmitActionLabel('Save access')
            ->schema([
                Select::make('user_id')->label('User')->required()->searchable()
                    ->getSearchResultsUsing(fn (string $search) => \App\Models\User::query()
                        ->where('email', 'like', '%' . $search . '%')->limit(20)->get()
                        ->mapWithKeys(fn ($u) => [$u->id => $u->name . ' (' . $u->email . ')'])->all())
                    ->getOptionLabelUsing(fn ($value) => ($u = \App\Models\User::find($value)) ? $u->name . ' (' . $u->email . ')' : (string) $value)
                    ->helperText('Type the e-mail address of the Paymenter account.'),
                Toggle::make('can_restart')->label('May restart the VPS'),
                Toggle::make('can_password')->label('May change the server password'),
                Toggle::make('can_rename')->label('May rename the VPS'),
                Toggle::make('can_disconnect')->label('May disconnect the VPS (stops monitoring)'),
                Toggle::make('can_connect')->label('May connect again (get a new install command)'),
            ])
            ->action(function (array $data) {
                $this->requirePermission('admin.controlx.access');
                $user = \App\Models\User::find($data['user_id'] ?? 0);
                if (! $user) {
                    Notification::make()->danger()->title('User not found')->send();

                    return;
                }
                VpsAccess::updateOrCreate(
                    ['vps_id' => $this->vpsId, 'user_id' => $user->id],
                    ['can_restart' => (bool) ($data['can_restart'] ?? false), 'can_password' => (bool) ($data['can_password'] ?? false),
                        'can_rename' => (bool) ($data['can_rename'] ?? false), 'can_disconnect' => (bool) ($data['can_disconnect'] ?? false),
                        'can_connect' => (bool) ($data['can_connect'] ?? false), 'granted_by' => auth()->id()]
                );
                AuditLog::record('access_granted', $this->record(), [
                    'user_id' => $user->id, 'restart' => (bool) ($data['can_restart'] ?? false), 'password' => (bool) ($data['can_password'] ?? false),
                    'rename' => (bool) ($data['can_rename'] ?? false), 'disconnect' => (bool) ($data['can_disconnect'] ?? false), 'connect' => (bool) ($data['can_connect'] ?? false),
                ]);
                Notification::make()->success()->title('Access saved')->body($user->email . ' can now open /controlx/my')->send();
            });
    }
}
