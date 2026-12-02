<?php

namespace Paymenter\Extensions\Others\InvoiceEditor\Admin\Pages;

use App\Classes\FilamentInput;
use App\Models\Extension as ExtensionModel;
use App\Models\Invoice;
use Filament\Actions\Action;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Paymenter\Extensions\Others\InvoiceEditor\InvoiceEditor;

/**
 * Own page in the admin sidebar: "Invoice Editor".
 * Settings are stored in the extension's normal settings rows,
 * so InvoiceEditor.php reads them exactly like before.
 */
class InvoiceEditorPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $title = 'Invoice Editor';

    protected static ?string $navigationLabel = 'Invoice Editor';

    protected static ?string $slug = 'invoice-editor';

    protected static ?int $navigationSort = 90;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-file-edit-line';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'ri-file-edit-fill';

    protected string $view = 'invoiceeditor::admin.editor';

    public ?array $data = [];

    public function mount(): void
    {
        $values = array_merge(InvoiceEditor::defaults(), array_filter(
            InvoiceEditor::loadSettings(),
            fn ($v) => $v !== null && $v !== ''
        ));

        // Checkboxes are stored as "1" / "0".
        foreach (InvoiceEditor::fieldList() as $field) {
            if ($field['type'] === 'checkbox') {
                $values[$field['name']] = filter_var($values[$field['name']] ?? false, FILTER_VALIDATE_BOOLEAN);
            }
        }

        $this->form->fill($values);
    }

    public function form(Schema $schema): Schema
    {
        $tabs = [];

        foreach (InvoiceEditor::fields() as $label => $fields) {
            $tabs[] = Tab::make($label)
                ->schema(fn () => array_map(fn ($field) => FilamentInput::convert($field), $fields));
        }

        return $schema
            ->components([
                Form::make([
                    Tabs::make('Tabs')
                        ->tabs($tabs)
                        ->persistTabInQueryString(),
                ])
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')
                                ->label('Save')
                                ->submit('save')
                                ->keyBindings(['mod+s']),
                        ]),
                    ]),
            ])
            ->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->label('Preview PDF')
                ->icon('ri-eye-line')
                ->color('gray')
                ->tooltip('Builds a PDF of your latest invoice with the SAVED settings')
                ->action(function () {
                    $invoice = Invoice::query()->latest('id')->first();

                    if (! $invoice) {
                        Notification::make()->title('Create at least one invoice to preview.')->warning()->send();

                        return null;
                    }

                    try {
                        $pdf = (new InvoiceEditor)->previewPdf($invoice);
                        $content = $pdf->output();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Preview failed')->body($e->getMessage())->danger()->send();

                        return null;
                    }

                    return response()->streamDownload(function () use ($content) {
                        echo $content;
                    }, 'invoice-preview.pdf', ['Content-Type' => 'application/pdf']);
                }),
        ];
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();

        $extension = ExtensionModel::where('extension', 'InvoiceEditor')->firstOrFail();

        foreach (InvoiceEditor::fieldList() as $field) {
            $name = $field['name'];
            $value = $data[$name] ?? null;

            if ($field['type'] === 'checkbox') {
                $value = $value ? '1' : '0';
            } elseif (is_array($value)) {
                $value = $value === [] ? null : json_encode($value);
            }

            $extension->settings()->updateOrCreate([
                'key' => $name,
                'settingable_id' => $extension->id,
                'settingable_type' => $extension->getMorphClass(),
            ], [
                'type' => 'string',
                'value' => $value,
                'encrypted' => false,
            ]);
        }

        Notification::make()
            ->title('Invoice settings saved')
            ->success()
            ->send();
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user
            && $user->hasPermission('admin.extensions.viewAny')
            && $user->hasPermission('admin.extensions.install');
    }
}
