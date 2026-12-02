<?php

namespace Paymenter\Extensions\Others\KYC\Admin\Resources\SettingsResource\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Paymenter\Extensions\Others\KYC\Admin\Resources\SettingsResource;
use Paymenter\Extensions\Others\KYC\Services\KycService;
use Paymenter\Extensions\Others\KYC\Support\KycSettings;

class ManageSettings extends Page
{
    protected static string $resource = SettingsResource::class;

    protected string $view = 'kyc::admin.settings';

    public ?array $data = [];

    public function getTitle(): string
    {
        return 'KYC settings';
    }

    public function getSubheading(): ?string
    {
        return 'Choose who must verify, what happens before verification and which emails customers receive.';
    }

    public function mount(): void
    {
        $this->form->fill(KycSettings::forForm());
    }

    public function form(Schema $schema): Schema
    {
        $on = fn (Get $get): bool => (bool) $get('kyc_enabled');
        $forcing = fn (Get $get): bool => $on($get) && (bool) $get('force_login');
        $holdMode = fn (Get $get): bool => $on($get) && $get('enforcement') === 'hold';
        $scoped = fn (Get $get): bool => $on($get) && $get('scope_mode') !== 'all';
        // checkout paths matter whenever orders can be blocked: Block mode, or forced KYC
        $paths = fn (Get $get): bool => $on($get) && ($get('enforcement') === 'block' || (bool) $get('force_login'));

        $toggle = fn (string $name, string $label, ?string $help = null) => Toggle::make($name)->label($label)->helperText($help)->onColor('info');

        $email = function (string $key, string $title, string $vars) {
            $default = KycService::defaultTemplate($key);

            return Section::make($title)->compact()->collapsible()->collapsed()->schema([
                TextInput::make("tpl_{$key}_subject")->label('Subject')->maxLength(250),
                Textarea::make("tpl_{$key}_body")->label('Message')->rows(6)
                    ->helperText("Simple HTML is allowed. Placeholders you can use: {$vars}")
                    ->hintAction(
                        Action::make("reset_tpl_{$key}")->label('Reset to default')->icon('heroicon-o-arrow-uturn-left')
                            ->action(function (Set $set) use ($key, $default) {
                                $set("tpl_{$key}_subject", $default['subject']);
                                $set("tpl_{$key}_body", $default['body']);
                            })
                    ),
            ]);
        };

        $selectAll = function (string $field, callable $options) {
            return [
                Action::make("all_{$field}")->label('Select all')->action(fn (Set $set) => $set($field, array_keys($options()))),
                Action::make("clear_{$field}")->label('Clear selection')->color('gray')->action(fn (Set $set) => $set($field, [])),
            ];
        };

        return $schema->statePath('data')->components([
            // ------------------------------------------------------------ A. General
            Section::make('General settings')
                ->description('The settings most stores need.')
                ->icon('heroicon-o-cog-6-tooth')
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    $toggle('kyc_enabled', 'Turn KYC on', 'When off, nothing is enforced: no forced KYC, order blocking, holds, reminders or suspensions. Existing records and documents are kept.')
                        ->live()->columnSpanFull(),

                    $toggle('force_login', 'Ask customers to verify right after login', 'They are sent to the KYC page until they finish. Staff are never forced.')
                        ->live()->visible($on)->columnSpanFull(),

                    Radio::make('force_scope')->label('Customers required to verify')
                        ->options(['all' => 'All customers (new and existing)', 'new_users' => 'Only customers who registered after KYC was installed'])
                        ->visible($forcing)->columnSpanFull(),

                    Radio::make('enforcement')->label('What happens before verification')
                        ->options([
                            'block' => 'Block new orders until the customer is verified',
                            'hold' => 'Allow the order, but do not activate the service until verified',
                        ])
                        ->live()->visible($on)->columnSpanFull(),

                    Radio::make('scope_mode')->label('Applicable products')
                        ->options([
                            'all' => 'All products',
                            'only' => 'Only the products / categories I select',
                            'except' => 'All products except the ones I select',
                        ])
                        ->helperText(fn (Get $get) => $get('scope_mode') === 'all' ? null : 'Pick the categories and products under "Advanced settings".')
                        ->live()->visible($on)->columnSpanFull(),

                    $toggle('top_banner', 'Show the "Finish your KYC" banner', 'Shown at the top of every page to customers who have not submitted (or were rejected).')->visible($on),
                    $toggle('cart_notice', 'Show a notice at checkout', 'A short heads-up on the cart and checkout pages.')->visible($on),
                    $toggle('require_free_orders', 'Require KYC for free orders', 'Only used when services are held until verified.')->visible($holdMode),
                ]),

            // ------------------------------------------------------------ B. Verification
            Section::make('Verification settings')
                ->description('Deadlines, reminders and what customers must upload.')
                ->icon('heroicon-o-identification')
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextInput::make('deadline_days')->label('Time allowed to complete KYC')->numeric()->integer()->minValue(0)->suffix('days')
                        ->helperText('0 = no deadline (existing-customer requests still use at least 1 day).')->visible($on),
                    Select::make('deadline_action')->label('Action if customer misses deadline')
                        ->options(['suspend' => 'Suspend their services (switched back on after KYC)', 'none' => 'Only alert staff'])
                        ->native(false)->selectablePlaceholder(false)->visible($on),
                    TextInput::make('reminder_days')->label('Send a reminder every')->numeric()->integer()->minValue(0)->suffix('days')
                        ->helperText('0 = no reminders.')->visible($on),
                    TextInput::make('max_file_mb')->label('Maximum upload size')->numeric()->integer()->minValue(1)->suffix('MB'),
                    $toggle('selfie_required', 'Require a live selfie', 'The customer must take the photo with the device camera (no gallery upload). Needs HTTPS.'),
                    TextInput::make('retention_days')->label('Delete documents after review')->numeric()->integer()->minValue(0)->suffix('days')
                        ->helperText('0 = keep documents until a staff member deletes them.'),
                ]),

            // ------------------------------------------------------------ C. Emails
            Section::make('Email customization')
                ->description('Edit the emails customers and staff receive. Leave a message unchanged to keep the built-in default.')
                ->icon('heroicon-o-envelope')
                ->collapsible()->collapsed()
                ->schema([
                    $email('reminder', 'Reminder email', '{name} {url} {deadline}'),
                    $email('existing', 'Existing customer request email', '{name} {url} {deadline}'),
                    $email('approved', 'KYC approved email', '{name}'),
                    $email('rejected', 'KYC rejected email', '{name} {reason} {url}'),
                    $email('staff', 'Staff notification email', '{name} {email} {url}'),
                ]),

            // ------------------------------------------------------------ D. Advanced
            Section::make('Advanced settings')
                ->description('Technical options. The defaults are fine for most stores.')
                ->icon('heroicon-o-wrench-screwdriver')
                ->collapsible()->collapsed()
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    Select::make('force_until')->label('Keep sending customers to KYC until')
                        ->options(['submitted' => 'They have submitted their documents (they can browse while under review)', 'approved' => 'Staff have approved their KYC'])
                        ->native(false)->selectablePlaceholder(false)->visible($forcing),
                    TagsInput::make('force_allow_paths')->label('Pages still open while KYC is pending')
                        ->placeholder('invoices/*')->helperText('Press Enter after each path. The KYC page, logout and admin are always open.')->visible($forcing),

                    TagsInput::make('blocked_paths')->label('Checkout pages to block')
                        ->placeholder('cart/*')->helperText('Visiting these pages sends unverified customers to the KYC page.')->visible($paths),
                    Select::make('require_mode')->label('Who is held (Hold mode)')
                        ->options(['all' => 'All new orders', 'new_users' => 'Only customers who registered after KYC was installed'])
                        ->helperText('Renewals of services that were already activated are never held.')
                        ->native(false)->selectablePlaceholder(false)->visible($holdMode),

                    Select::make('scope_category_ids')->label('Categories')->multiple()->searchable()->preload()
                        ->options(fn () => KycSettings::categoryOptions())
                        ->helperText('Sub-categories are included automatically.')
                        ->hintActions($selectAll('scope_category_ids', fn () => KycSettings::categoryOptions()))
                        ->visible($scoped),
                    Select::make('scope_product_ids')->label('Products')->multiple()->searchable()->preload()
                        ->options(fn () => KycSettings::productOptions())
                        ->hintActions($selectAll('scope_product_ids', fn () => KycSettings::productOptions()))
                        ->visible($scoped),

                    $toggle('auto_request_existing', 'Ask existing customers automatically', 'Once, right after install or upgrade, every existing customer is emailed and their deadline starts. The "Request KYC from existing customers" button on the Verifications page works either way.')
                        ->visible($on)->columnSpanFull(),
                    TagsInput::make('staff_emails')->label('Staff alert email addresses')
                        ->nestedRecursiveRules(['email'])->placeholder('name@example.com')
                        ->helperText('Leave empty to alert every admin / staff user.')->columnSpanFull(),
                    TextInput::make('accent_color')->label('Accent color (optional)')
                        ->placeholder('#0ea5e9')->helperText('Any CSS color, for example #0ea5e9 or hsl(199,89%,48%).'),
                ]),
        ]);
    }

    public function save(): void
    {
        $this->form->getState(); // validates what is visible
        $state = $this->form->getRawState(); // hidden settings keep their stored value

        if (!KycSettings::save($state)) {
            Notification::make()->title('KYC extension settings were not found. Enable the extension first.')->danger()->send();

            return;
        }

        Notification::make()->title('Settings saved')->success()->send();
    }
}
