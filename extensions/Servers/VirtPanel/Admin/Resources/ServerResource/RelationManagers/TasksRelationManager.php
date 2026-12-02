<?php

namespace Paymenter\Extensions\Servers\VirtPanel\Admin\Resources\ServerResource\RelationManagers;

use Exception;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Paymenter\Extensions\Servers\VirtPanel\Models\Task;
use Paymenter\Extensions\Servers\VirtPanel\Services\VmService;

class TasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $model = Task::class;

    protected static ?string $title = 'Tasks';

    public function table(Table $table): Table
    {
        $this->syncRunningTasks();

        return $table
            ->recordTitleAttribute('upid')
            ->columns([
                TextColumn::make('type')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                TextColumn::make('upid')
                    ->label('UPID')
                    ->limit(28)
                    ->tooltip(fn (Task $record) => $record->upid)
                    ->copyable()
                    ->copyMessage('UPID copied'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'success' => 'success',
                        'failed' => 'danger',
                        default => 'warning',
                    })
                    ->formatStateUsing(fn (string $state) => ucfirst($state)),
                TextColumn::make('actor.name')
                    ->label('By')
                    ->placeholder('system'),
                TextColumn::make('started_at')
                    ->label('Started')
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
                TextColumn::make('finished_at')
                    ->label('Finished')
                    ->since()
                    ->dateTimeTooltip()
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('error')
                    ->limit(40)
                    ->tooltip(fn (Task $record) => $record->error)
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'running' => 'Running',
                        'success' => 'Success',
                        'failed' => 'Failed',
                    ]),
            ])
            ->headerActions([
                //
            ])
            ->recordActions([
                //
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('id', 'desc')
            ->poll('15s');
    }

    /**
     * One-shot sync of still-running tasks against PVE (non-blocking GET per
     * task) so this table converges without a manual refresh. Runs on poll too.
     */
    private function syncRunningTasks(): void
    {
        $running = $this->ownerRecord->tasks()->where('status', 'running')->limit(10)->get();

        if ($running->isEmpty()) {
            return;
        }

        try {
            $vm = new VmService($this->ownerRecord);

            foreach ($running as $task) {
                $vm->syncTask($task);
            }
        } catch (Exception) {
            // Node unreachable — the next poll retries; the table just shows stale rows
        }
    }
}
