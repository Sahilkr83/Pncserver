<?php

namespace App\Admin\Pages\Reseller;

use App\Models\Product;
use App\Models\User;
use App\ResellerCore\Activity;
use App\ResellerCore\Application;
use App\ResellerCore\Eligibility;
use App\ResellerCore\Settings;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DatabaseSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class ProgramSettings extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = 'Reseller Management';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-settings-3-line';

    protected static ?string $title = 'Settings';

    protected static ?string $slug = 'reseller/settings';

    protected static ?int $navigationSort = 5;

    protected string $view = 'admin.reseller.settings';

    public ?array $data = [];

    #[Locked]
    public int $revision;

    #[Locked]
    public int $unavailableProducts = 0;

    public static function canAccess(): bool
    {
        return (auth()->user()?->hasPermission('admin.reseller.settings.manage') ?? false)
            && DatabaseSchema::hasTable('reseller_settings');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $settings = Settings::findOrFail(1);
        $this->revision = $settings->revision;
        $configuration = $settings->configuration;
        $configuration['minimum_services'] = Eligibility::minimum($configuration);
        $savedProducts = $configuration['products'];
        $configuration['products'] = array_values(array_intersect($savedProducts, $this->supportedProductIds()->all()));
        $this->unavailableProducts = count($savedProducts) - count($configuration['products']);
        $this->form->fill($configuration);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('General')->schema([
                Toggle::make('enabled')->label('Accept new applications'),
                TextInput::make('title')->required()->maxLength(160),
                Textarea::make('description')->required()->maxLength(4000),
                Textarea::make('benefits')->label('Benefits, one per line')->maxLength(4000),
                TextInput::make('success_message')->required()->maxLength(500),
            ]),
            Section::make('Eligibility')->schema([
                Select::make('products')->label('Eligible products')->multiple()->searchable()->live()->maxItems(100)
                    ->options(fn (): array => Product::with(['category:id,name', 'server:id,name,extension'])->orderBy('name')->get()
                        ->mapWithKeys(function (Product $product): array {
                            $category = $product->category?->name ?? 'Uncategorized';
                            $provider = $product->server?->extension;
                            $compatibility = isset(Eligibility::providers()[$provider]) ? '' : ' · Unsupported verification';

                            return [$product->id => "{$product->name} · $category · " . ($provider ?? 'No provider') . $compatibility];
                        })->all())
                    ->disableOptionWhen(fn ($value): bool => !$this->supportedProductIds()->contains((int) $value))
                    ->helperText(fn (Get $get): string => count((array) $get('products')) . ' selected. Unsupported products require an authoritative machine allocation verifier.'
                        . ($this->unavailableProducts ? " Saving will clear {$this->unavailableProducts} unavailable selections." : '')),
                Actions::make([
                    Action::make('selectSupportedProducts')->label('Select all supported products')->color('gray')
                        ->visible(fn (): bool => $this->supportedProductIds()->count() <= 100)
                        ->action(fn () => $this->selectSupportedProducts()),
                    Action::make('clearProducts')->label('Clear selection')->color('gray')
                        ->action(fn () => $this->clearProducts()),
                ]),
                TextInput::make('minimum_services')->label('Minimum qualifying active services')
                    ->integer()->minValue(1)->maxValue(Eligibility::MAXIMUM_MINIMUM)->required()->default(1),
                Toggle::make('reapply')->label('Allow reapplication after rejection'),
                TextInput::make('wait_days')->label('Reapplication waiting period (days)')->integer()->minValue(0)->maxValue(3650)->required(),
            ]),
            Section::make('Wallet activation')->description('The default ₹5,000 is non-refundable usable wallet credit. Applications do not collect a payment.')->schema([
                TextInput::make('funding_minor')->label('Initial wallet funding (paise)')->integer()->minValue(1)->maxValue(100000000)->required(),
            ]),
            Section::make('Legal')->schema([
                Textarea::make('terms')->label('Reseller terms and conditions')->required()->maxLength(16000),
            ]),
            Section::make('Notifications')->schema([
                Toggle::make('notify_admins')->label('Notify designated administrators on submission'),
                Toggle::make('notify_customer')->label('Notify customers about changes'),
                Select::make('recipients')->label('Administrator notification recipients')->multiple()->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => User::whereNotNull('role_id')
                        ->where('email', 'like', '%' . $search . '%')->limit(50)->pluck('email', 'id')->all())
                    ->getOptionLabelsUsing(fn (array $values): array => User::whereKey($values)->whereNotNull('role_id')->pluck('email', 'id')->all()),
            ]),
        ]);
    }

    private function supportedProductIds(): \Illuminate\Support\Collection
    {
        return once(fn () => Eligibility::supportedProducts()->pluck('id'));
    }

    public function selectSupportedProducts(): void
    {
        abort_unless(static::canAccess(), 403);
        $ids = $this->supportedProductIds();
        if ($ids->count() > 100) {
            throw ValidationException::withMessages(['data.products' => 'Choose up to 100 products using the product selector.']);
        }
        $this->data['products'] = $ids->all();
    }

    public function clearProducts(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->data['products'] = [];
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $settings = Settings::findOrFail(1);

        $archived = $settings->configuration['terms_history'] ?? [];
        $snapshots = Application::query()->where('terms_version', '<', $settings->terms_version)
            ->whereNotIn('terms_version', array_keys($archived))->selectRaw('MIN(id)')->groupBy('terms_version');
        $history = Application::whereIn('id', $snapshots)->pluck('terms', 'terms_version')->all() + $archived;
        ksort($history);

        return ['termsVersion' => $settings->terms_version, 'termsHistory' => $history];
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $data = Validator::make($this->form->getState(), [
            'enabled' => ['required', 'boolean'], 'title' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:4000'], 'benefits' => ['nullable', 'string', 'max:4000'],
            'funding_minor' => ['required', 'integer', 'between:1,100000000'],
            'minimum_services' => ['required', 'integer', 'between:1,' . Eligibility::MAXIMUM_MINIMUM],
            'products' => ['array', 'max:100'],
            'products.*' => ['integer', 'distinct', Rule::exists('products', 'id')],
            'reapply' => ['required', 'boolean'], 'wait_days' => ['required', 'integer', 'between:0,3650'],
            'terms' => ['required', 'string', 'max:16000'],
            'success_message' => ['required', 'string', 'max:500'],
            'notify_admins' => ['required', 'boolean'], 'notify_customer' => ['required', 'boolean'],
            'recipients' => ['array', 'max:50'], 'recipients.*' => ['integer', 'distinct', Rule::exists('users', 'id')->whereNotNull('role_id')],
        ])->validate();
        $data['benefits'] = $data['benefits'] ?? '';
        $data['recipients'] = array_map('intval', $data['recipients'] ?? []);
        $data['products'] = array_map('intval', $data['products'] ?? []);
        $data['funding_minor'] = (int) $data['funding_minor'];
        $data['wait_days'] = (int) $data['wait_days'];
        $data['minimum_services'] = (int) $data['minimum_services'];

        $this->revision = DB::transaction(function () use ($data) {
            $settings = Settings::query()->lockForUpdate()->findOrFail(1);
            if ($settings->revision !== $this->revision) {
                throw ValidationException::withMessages(['data.title' => 'Settings changed. Reload the page before saving.']);
            }
            if (Eligibility::supportedProducts()->whereKey($data['products'])->count() !== count($data['products'])) {
                throw ValidationException::withMessages(['data.products' => 'Choose only existing products with supported allocation verification.']);
            }
            $before = $settings->configuration;
            $changed = array_keys(array_filter($data, fn ($value, $key) => $value !== ($before[$key] ?? null), ARRAY_FILTER_USE_BOTH));
            if ($changed) {
                $settings->configuration = array_replace($before, $data);
                $settings->revision++;
                if (in_array('terms', $changed, true)) {
                    $history = $before['terms_history'] ?? [];
                    $history[$settings->terms_version] = $before['terms'];
                    $settings->configuration = array_replace($settings->configuration, ['terms_history' => $history]);
                    $settings->terms_version++;
                }
                $settings->saveOrFail();
                $metadata = ['fields' => $changed, 'terms_version' => $settings->terms_version];
                foreach (array_intersect($changed, ['products', 'minimum_services']) as $key) {
                    $metadata[$key] = ['before' => $before[$key] ?? ($key === 'products' ? [] : 1), 'after' => $data[$key]];
                }
                Activity::record(auth()->user(), 'settings_updated', metadata: $metadata);
            }
            return $settings->revision;
        });
        $this->unavailableProducts = 0;
        Notification::make()->title('Reseller settings saved')->success()->send();
    }
}
