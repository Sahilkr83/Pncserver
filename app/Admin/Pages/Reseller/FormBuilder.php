<?php

namespace App\Admin\Pages\Reseller;

use App\ResellerCore\Activity;
use App\ResellerCore\FormSchema;
use App\ResellerCore\FormVersion;
use App\ResellerCore\Settings;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DatabaseSchema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class FormBuilder extends Page
{
    use WithPagination;

    protected static string|\UnitEnum|null $navigationGroup = 'Reseller Management';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-list-settings-line';

    protected static ?string $title = 'Form Builder';

    protected static ?string $slug = 'reseller/form-builder';

    protected static ?int $navigationSort = 4;

    protected string $view = 'admin.reseller.form-builder';

    public ?array $data = [];

    #[Locked]
    public int $draftRevision;

    #[Locked]
    public ?array $previewFields = null;

    #[Locked]
    public array $fieldIds = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return ($user?->hasPermission('admin.reseller.forms.manage') || $user?->hasPermission('admin.reseller.forms.publish'))
            && DatabaseSchema::hasTable('reseller_settings');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->fillDraft(Settings::findOrFail(1));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Repeater::make('fields')->label('Application fields')
                ->schema([
                    TextInput::make('label')->required()->maxLength(160),
                    Select::make('type')->options(FormSchema::TYPES)->required()->default('text')->live(),
                    TextInput::make('placeholder')->maxLength(160),
                    Textarea::make('help')->maxLength(1000),
                    Toggle::make('required')->default(false),
                    Toggle::make('enabled')->default(true),
                    TextInput::make('min_length')->integer()->minValue(0)->visible(fn (Get $get) => in_array($get('type'), FormSchema::LENGTH, true)),
                    TextInput::make('max_length')->integer()->minValue(1)->maxValue(config('reseller.max_answer_length'))->visible(fn (Get $get) => in_array($get('type'), FormSchema::LENGTH, true)),
                    TextInput::make('min_value')->numeric()->visible(fn (Get $get) => $get('type') === 'number'),
                    TextInput::make('max_value')->numeric()->visible(fn (Get $get) => $get('type') === 'number'),
                    Select::make('document_category')->label('Expected document category')->options(FormSchema::DOCUMENT_CATEGORIES)->live()
                        ->visible(fn (Get $get) => $get('type') === 'document'),
                    TextInput::make('document_other')->label('Other category name')->maxLength(120)
                        ->visible(fn (Get $get) => $get('type') === 'document' && $get('document_category') === 'other'),
                    Select::make('document_formats')->label('Allowed formats')->options(FormSchema::DOCUMENT_FORMATS)->multiple()->default(['jpeg', 'png', 'webp'])
                        ->visible(fn (Get $get) => $get('type') === 'document'),
                    TextInput::make('document_max_mb')->label('Maximum upload size in MiB')->integer()->minValue(1)->maxValue(5)->default(5)
                        ->visible(fn (Get $get) => $get('type') === 'document'),
                    ...array_map(fn ($flag, $label) => Toggle::make($flag)->label($label)->default(true)
                        ->visible(fn (Get $get) => $get('type') === 'document'), array_keys(FormSchema::DOCUMENT_FLAGS), array_values(FormSchema::DOCUMENT_FLAGS)),
                    Textarea::make('document_mapping')->label('Extraction mapping')->helperText(function (): string {
                            $targetFields = collect($this->data['fields'] ?? [])->only(array_keys($this->fieldIds))
                                ->filter(fn ($field) => ($field['enabled'] ?? false) && in_array($field['type'] ?? null, ['text', 'textarea', 'date'], true))
                                ->map(fn ($field, $key) => $field['label'] . ' (' . $this->fieldIds[$key] . ')')
                                ->implode(', ');

                            return 'Enter one value=field UUID per line. Values: ' . implode(', ', FormSchema::DOCUMENT_VALUES)
                                . '. Saved eligible targets: ' . ($targetFields ?: 'none; save the target fields first.');
                        })
                        ->maxLength(700)->visible(fn (Get $get) => $get('type') === 'document'),
                    Textarea::make('options')->label('Options, one per line')->maxLength(5000)->visible(fn (Get $get) => in_array($get('type'), FormSchema::CHOICES, true)),
                ])->columns(2)->maxItems(config('reseller.max_fields'))->cloneable()->reorderable()->reorderableWithButtons()->collapsible()
                ->itemLabel(fn (array $state): ?string => $state['label'] ?? null)
                ->disabled(fn () => !auth()->user()->hasPermission('admin.reseller.forms.manage')),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess() && auth()->user()->hasPermission('admin.reseller.forms.manage'), 403);
        $fields = $this->submittedFields();
        $settings = DB::transaction(function () use ($fields) {
            $settings = $this->lockedDraft();
            $settings->draft_fields = FormSchema::normalize($fields, $settings->draft_fields);
            $settings->draft_revision++;
            $settings->saveOrFail();
            return $settings;
        });
        $this->fillDraft($settings);
        Notification::make()->title('Draft saved')->success()->send();
    }

    public function preview(): void
    {
        abort_unless(static::canAccess(), 403);
        $draft = Settings::findOrFail(1)->draft_fields;
        $this->previewFields = auth()->user()->hasPermission('admin.reseller.forms.manage')
            ? FormSchema::normalize($this->submittedFields(), $draft)
            : $draft;
    }

    public function previewVersion(int $versionId): void
    {
        abort_unless(static::canAccess(), 403);
        $this->previewFields = FormVersion::findOrFail($versionId)->fields;
    }

    public function publish(): void
    {
        abort_unless(static::canAccess() && auth()->user()->hasPermission('admin.reseller.forms.publish'), 403);
        $this->publishForm();
        Notification::make()->title('Saved draft published')->success()->send();
    }

    public function initializeDefault(): void
    {
        abort_unless(static::canAccess() && auth()->user()->hasPermission('admin.reseller.forms.publish'), 403);
        $this->publishForm(initialize: true);
        Notification::make()->title('Default application form published')->success()->send();
    }

    private function publishForm(bool $initialize = false): void
    {
        $settings = DB::transaction(function () use ($initialize) {
            $settings = $this->lockedDraft();
            if ($initialize) {
                if ($settings->active_form_id !== null || FormVersion::exists()
                    || $settings->draft_fields) {
                    throw ValidationException::withMessages(['data.fields' => 'Existing forms or a customized draft must be published through the normal workflow.']);
                }
                $settings->draft_fields = FormSchema::defaults();
            }

            if (!$settings->draft_fields) {
                throw ValidationException::withMessages(['data.fields' => 'Save a draft with application fields before publishing.']);
            }

            if (FormSchema::requiresDocumentProcessing($settings->draft_fields)) {
                throw ValidationException::withMessages(['data.fields' => __('reseller.queue.documents_unavailable')]);
            }

            $version = new FormVersion;
            $version->forceFill([
                'fields' => $settings->draft_fields, 'published_by' => auth()->id(), 'published_at' => now(),
            ])->saveOrFail();
            $settings->active_form_id = $version->id;
            $settings->draft_revision++;
            $settings->saveOrFail();
            Activity::record(auth()->user(), 'form_published', metadata: ['version_id' => $version->id]);

            return $settings;
        });
        if ($initialize) {
            $this->fillDraft($settings);
        } else {
            $this->draftRevision = $settings->draft_revision;
        }
    }

    public function restore(int $versionId): void
    {
        abort_unless(static::canAccess() && auth()->user()->hasPermission('admin.reseller.forms.manage'), 403);
        $settings = DB::transaction(function () use ($versionId) {
            $settings = $this->lockedDraft();
            $settings->draft_fields = FormVersion::findOrFail($versionId)->fields;
            $settings->draft_revision++;
            $settings->saveOrFail();
            return $settings;
        });
        $this->fillDraft($settings);
        Notification::make()->title('Version restored as draft')->success()->send();
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);

        $settings = Settings::findOrFail(1);

        return [
            'versions' => FormVersion::latest('id')->paginate(15),
            'active' => $settings->active_form_id,
            'canInitialize' => $settings->active_form_id === null
                && !$settings->draft_fields
                && !FormVersion::exists(),
        ];
    }

    private function lockedDraft(): Settings
    {
        $settings = Settings::query()->lockForUpdate()->findOrFail(1);
        if ($settings->draft_revision !== $this->draftRevision) {
            throw ValidationException::withMessages(['data.fields' => 'The draft changed. Reload the page before continuing.']);
        }

        return $settings;
    }

    private function fillDraft(Settings $settings): void
    {
        $this->draftRevision = $settings->draft_revision;
        $this->previewFields = null;
        $this->form->fill(['fields' => array_map(function (array $field) {
            unset($field['id']);
            if (isset($field['document_mapping'])) {
                $mapping = $field['document_mapping'];
                $field['document_mapping'] = implode("\n", array_map(fn ($key) => "$key={$mapping[$key]}", array_keys($mapping)));
            }
            $field['options'] = implode("\n", $field['options'] ?? []);
            return $field;
        }, $settings->draft_fields)]);
        $this->fieldIds = array_combine(array_keys($this->data['fields'] ?? []), array_column($settings->draft_fields, 'id'));
    }

    private function submittedFields(): array
    {
        $keys = array_keys($this->data['fields'] ?? []);
        $fields = array_values($this->form->getState()['fields'] ?? []);
        foreach ($fields as $index => &$field) {
            $field['id'] = $this->fieldIds[$keys[$index] ?? ''] ?? null;
        }

        return $fields;
    }
}
