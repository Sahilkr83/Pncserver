<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Paymenter\Extensions\Others\PNCSupport\Services\NativeImporter;
use Paymenter\Extensions\Others\PNCSupport\Services\Schema;

/**
 * Safe migration from the native ticket system. Copy, never move: native
 * tickets, messages and attachments are not modified.
 */
class SupportImport extends Page
{
    protected static string|\UnitEnum|null $navigationGroup = 'PNC Support';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-download-cloud-2-line';

    protected static ?string $navigationLabel = 'Import Tickets';

    protected static ?int $navigationSort = 90;

    protected static ?string $title = 'Support: import native tickets';

    protected string $view = 'pncsupport::admin.import';

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasPermission('admin.pncsupport.settings.manage');
    }

    #[Computed]
    public function ready(): bool
    {
        return Schema::ready();
    }

    #[Computed]
    public function stats(): array
    {
        if (!Schema::ready()) {
            return ['native' => 0, 'imported' => 0, 'pending' => 0];
        }

        $native = DB::table('tickets')->count();
        $imported = DB::table('pncsupport_tickets')->count();

        return ['native' => $native, 'imported' => $imported, 'pending' => max(0, $native - $imported)];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')
                ->label('Import native tickets')
                ->icon('ri-download-cloud-2-line')
                ->requiresConfirmation()
                ->modalDescription('Copies PNC data (department, status, priority, response times) for existing tickets. Native tickets, messages and attachments are not changed. Safe to run again.')
                ->visible(fn () => Schema::ready())
                ->action(function () {
                    abort_unless(static::canAccess(), 403);

                    $result = NativeImporter::run();

                    unset($this->stats);

                    Notification::make()
                        ->title("Imported {$result['imported']} ticket(s), {$result['failed']} failed")
                        ->color($result['failed'] ? 'warning' : 'success')
                        ->send();
                }),
        ];
    }
}
