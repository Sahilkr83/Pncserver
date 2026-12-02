<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Admin\Pages;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Paymenter\Extensions\Servers\ProxmoxVE\Models\Setting;

class Settings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|\UnitEnum|null $navigationGroup = 'Proxmox VE';

    protected static ?int $navigationSort = 100;

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'Proxmox VE Settings';

    protected static ?string $slug = 'proxmoxve-settings';

    protected string $view = 'proxmoxve::admin.settings';

    public ?array $data = [];

    public function mount(): void
    {
        Setting::seedDefaults();

        $values = [];
        foreach (array_keys(Setting::defaults()) as $key) {
            $values[$key] = Setting::get($key);
        }

        $this->form->fill($values);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([
                    Section::make('Rate limits')
                        ->description('These limits apply to customer-facing actions in the Proxmox VE client area. 0 = unlimited (not recommended).')
                        ->columns(2)
                        ->schema($this->rateLimitInputs()),
                ])
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')
                                ->label('Save settings')
                                ->submit('save')
                                ->keyBindings(['mod+s']),
                        ]),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $data = $this->form->getState();

        foreach ($data as $key => $value) {
            Setting::set($key, (int) $value);
        }

        Notification::make()
            ->title('Proxmox VE settings saved')
            ->success()
            ->send();
    }

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user !== null && $user->hasPermission('admin.proxmoxve.update');
    }

    private function rateLimitInputs(): array
    {
        $groups = [
            'General actions' => ['rate_limit_general'],
            'Console' => ['rate_limit_console'],
            'IP rotation requests' => ['rate_limit_ip_rotation_request', 'rate_limit_ip_rotation_cancel'],
            'Settings (hostname / onboot)' => ['rate_limit_settings_hostname', 'rate_limit_settings_onboot'],
        ];

        $inputs = [];
        foreach ($groups as $label => $prefixes) {
            foreach ($prefixes as $prefix) {
                $inputs[] = TextInput::make($prefix . '_max_attempts')
                    ->label($this->labelFromKey($prefix) . ' max attempts')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(1000)
                    ->required()
                    ->default(Setting::get($prefix . '_max_attempts'));

                $inputs[] = TextInput::make($prefix . '_decay_seconds')
                    ->label($this->labelFromKey($prefix) . ' decay (seconds)')
                    ->numeric()
                    ->minValue(1)
                    ->maxValue(86400)
                    ->required()
                    ->default(Setting::get($prefix . '_decay_seconds'));
            }
        }

        return $inputs;
    }

    private function labelFromKey(string $key): string
    {
        return ucwords(str_replace(['rate_limit_', '_'], ['', ' '], $key));
    }
}
