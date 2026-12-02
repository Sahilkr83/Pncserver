<?php

namespace Paymenter\Extensions\Others\PNCSupport\Admin\Resources;

use App\Models\User;
use Carbon\Carbon;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\SupportTicketResource\Pages\ListSupportTickets;
use Paymenter\Extensions\Others\PNCSupport\Admin\Resources\SupportTicketResource\Pages\ViewSupportTicket;
use Paymenter\Extensions\Others\PNCSupport\Models\Department;
use Paymenter\Extensions\Others\PNCSupport\Models\Priority;
use Paymenter\Extensions\Others\PNCSupport\Models\Status;
use Paymenter\Extensions\Others\PNCSupport\Models\Tag;
use Paymenter\Extensions\Others\PNCSupport\Models\TicketMeta;
use Paymenter\Extensions\Others\PNCSupport\Services\Access;
use Paymenter\Extensions\Others\PNCSupport\Services\Assignment;
use Paymenter\Extensions\Others\PNCSupport\Services\AuditLog;
use Paymenter\Extensions\Others\PNCSupport\Services\Sla;
use Paymenter\Extensions\Others\PNCSupport\Services\TicketSync;

class SupportTicketResource extends Resource
{
    protected static ?string $model = TicketMeta::class;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-customer-service-2-line';

    protected static string|\UnitEnum|null $navigationGroup = 'PNC Support';

    protected static ?string $navigationLabel = 'Tickets';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'ticket';

    protected static ?string $slug = 'pnc-support-tickets';

    public static function canViewAny(): bool
    {
        return Access::can(auth()->user(), 'tickets.view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    /**
     * Department scoping happens here, so list, bulk actions, filters and the
     * view page can never reach a ticket the staff member may not see.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['ticket.user', 'ticket.assignedTo', 'status', 'priority', 'department', 'tags']);

        return Access::scope($query, auth()->user());
    }

    public static function staffOptions(): array
    {
        return Access::staff()->mapWithKeys(fn (User $u) => [$u->id => $u->name])->all();
    }

    private static function colorOf(?string $color): string
    {
        return match ($color) {
            'blue' => 'info', 'green' => 'success', 'amber' => 'warning', 'red' => 'danger', default => 'gray',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('ticket_id')->label('ID')->prefix('#')->sortable()->searchable(),
                TextColumn::make('ticket.user.first_name')
                    ->label('Customer')
                    ->state(fn (TicketMeta $r) => $r->ticket?->user?->name)
                    ->searchable(['ticket.user.first_name', 'ticket.user.last_name', 'ticket.user.email']),
                TextColumn::make('ticket.subject')->label('Subject')->limit(50)->searchable()->wrap(),
                TextColumn::make('department.name')->label('Department')->placeholder('—')->badge(),
                TextColumn::make('priority.name')->label('Priority')->badge()->placeholder('—')
                    ->color(fn (TicketMeta $r) => self::colorOf($r->priority?->color)),
                TextColumn::make('status.name')->label('Status')->badge()->placeholder('—')
                    ->color(fn (TicketMeta $r) => self::colorOf($r->status?->color)),
                TextColumn::make('ticket.assignedTo.first_name')->label('Assigned')
                    ->state(fn (TicketMeta $r) => $r->ticket?->assignedTo?->name)->placeholder('Unassigned'),
                TextColumn::make('tags.name')->badge()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('ticket.created_at')->label('Created')->since()->sortable(),
                TextColumn::make('updated_at')->label('Last reply')->since()->sortable()
                    ->state(fn (TicketMeta $r) => collect([$r->last_staff_reply_at, $r->last_customer_reply_at])->filter()->max() ?: $r->ticket?->created_at),
                TextColumn::make('first_response_at')->label('Response time')
                    ->state(fn (TicketMeta $r) => $r->first_response_at && $r->ticket
                        ? $r->ticket->created_at->diffForHumans($r->first_response_at, true)
                        : null)
                    ->placeholder('—'),
                TextColumn::make('sla')->label('SLA')->badge()
                    ->state(fn (TicketMeta $r) => $r->isOverdue() ? 'Overdue' : null)->color('danger')->placeholder(''),
            ])
            ->filters([
                SelectFilter::make('status_id')->label('Status')->options(fn () => Status::orderBy('sort_order')->pluck('name', 'id')->all()),
                SelectFilter::make('priority_id')->label('Priority')->options(fn () => Priority::orderBy('weight')->pluck('name', 'id')->all()),
                SelectFilter::make('department_id')->label('Department')->options(fn () => Department::orderBy('name')->pluck('name', 'id')->all()),
                SelectFilter::make('assigned')->label('Assigned staff')->options(fn () => self::staffOptions())
                    ->query(fn (Builder $q, array $data) => filled($data['value'] ?? null)
                        ? $q->whereHas('ticket', fn ($t) => $t->where('assigned_to', (int) $data['value']))
                        : $q),
                Filter::make('unassigned')->label('Unassigned only')->toggle()
                    ->query(fn (Builder $q) => $q->whereHas('ticket', fn ($t) => $t->whereNull('assigned_to'))),
                Filter::make('overdue')->label('Overdue only')->toggle()
                    ->query(fn (Builder $q) => $q->whereHas('status', fn ($s) => $s->whereNotIn('behavior', ['resolved', 'closed', 'on_hold']))
                        ->where(fn ($w) => $w
                            ->where(fn ($x) => $x->whereNull('first_response_at')->whereNotNull('sla_first_due_at')->where('sla_first_due_at', '<', now()))
                            ->orWhere(fn ($x) => $x->whereNotNull('sla_resolution_due_at')->where('sla_resolution_due_at', '<', now())))),
                Filter::make('customer')->label('Customer')
                    ->schema([TextInput::make('customer')->label('Customer name or e-mail')])
                    ->query(function (Builder $q, array $data) {
                        $term = trim((string) ($data['customer'] ?? ''));
                        if ($term === '') {
                            return $q;
                        }
                        $like = '%' . addcslashes($term, '%_\\') . '%';

                        return $q->whereHas('ticket.user', fn ($u) => $u->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhere('email', 'like', $like));
                    }),
                SelectFilter::make('tags')->label('Tag')->multiple()->options(fn () => Tag::orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $q, array $data) => !empty($data['values'])
                        ? $q->whereHas('tags', fn ($t) => $t->whereIn('pncsupport_tags.id', array_map('intval', $data['values'])))
                        : $q),
                Filter::make('created')->label('Created')
                    ->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $q, array $data) => $q->whereHas('ticket', fn ($t) => $t
                        ->when($data['from'] ?? null, fn ($x, $d) => $x->where('created_at', '>=', Carbon::parse($d)->startOfDay()))
                        ->when($data['until'] ?? null, fn ($x, $d) => $x->where('created_at', '<=', Carbon::parse($d)->endOfDay())))),
            ])
            ->recordUrl(fn (TicketMeta $record) => static::getUrl('view', ['record' => $record]))
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('assign')->label('Assign to…')->icon('ri-user-add-line')
                        ->visible(fn () => Access::can(auth()->user(), 'tickets.assign'))
                        ->schema([Select::make('user_id')->label('Staff member')->options(fn () => self::staffOptions())->placeholder('Unassign')])
                        ->action(function (Collection $records, array $data) {
                            abort_unless(Access::can(auth()->user(), 'tickets.assign'), 403);
                            foreach ($records as $meta) {
                                if (Access::canSee(auth()->user(), $meta)) {
                                    Assignment::assign($meta->ticket, filled($data['user_id']) ? (int) $data['user_id'] : null, auth()->id());
                                }
                            }
                            Notification::make()->title('Assignment updated')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                    BulkAction::make('status')->label('Change status…')->icon('ri-flow-chart')
                        ->visible(fn () => Access::can(auth()->user(), 'tickets.reply'))
                        ->schema([Select::make('status')->options(fn () => Status::orderBy('sort_order')->pluck('name', 'key')->all())->required()])
                        ->action(function (Collection $records, array $data) {
                            abort_unless(Access::can(auth()->user(), 'tickets.reply'), 403);
                            foreach ($records as $meta) {
                                if (Access::canSee(auth()->user(), $meta)) {
                                    TicketSync::setStatus($meta->ticket, $data['status'], auth()->id(), 'Bulk action', notify: true);
                                    AuditLog::record('ticket.status_changed', 'ticket', $meta->ticket_id, ['status' => $data['status'], 'bulk' => true]);
                                }
                            }
                            Notification::make()->title('Status updated')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                    BulkAction::make('priority')->label('Change priority…')->icon('ri-flag-line')
                        ->visible(fn () => Access::can(auth()->user(), 'tickets.reply'))
                        ->schema([Select::make('priority_id')->label('Priority')->options(fn () => Priority::orderBy('weight')->pluck('name', 'id')->all())->required()])
                        ->action(function (Collection $records, array $data) {
                            abort_unless(Access::can(auth()->user(), 'tickets.reply'), 403);
                            $priority = Priority::findOrFail($data['priority_id']);
                            foreach ($records as $meta) {
                                if (Access::canSee(auth()->user(), $meta)) {
                                    $meta->update(['priority_id' => $priority->id]);
                                    $meta->ticket->update(['priority' => $priority->key]);
                                    Sla::apply($meta->refresh(), $meta->ticket);
                                    AuditLog::record('ticket.priority_changed', 'ticket', $meta->ticket_id, ['priority' => $priority->key, 'bulk' => true]);
                                }
                            }
                            Notification::make()->title('Priority updated')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                    BulkAction::make('close')->label('Close tickets')->icon('ri-close-circle-line')->color('danger')->requiresConfirmation()
                        ->visible(fn () => Access::can(auth()->user(), 'tickets.reply'))
                        ->action(function (Collection $records) {
                            abort_unless(Access::can(auth()->user(), 'tickets.reply'), 403);
                            foreach ($records as $meta) {
                                if (Access::canSee(auth()->user(), $meta)) {
                                    TicketSync::setStatus($meta->ticket, 'closed', auth()->id(), 'Closed in bulk', notify: true);
                                    AuditLog::record('ticket.closed', 'ticket', $meta->ticket_id, ['bulk' => true]);
                                }
                            }
                            Notification::make()->title('Tickets closed')->success()->send();
                        })->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->defaultSort('ticket_id', 'desc')
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25);
    }

    public static function getWidgets(): array
    {
        return [\Paymenter\Extensions\Others\PNCSupport\Admin\Widgets\SupportOverview::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSupportTickets::route('/'),
            'view' => ViewSupportTicket::route('/{record}'),
        ];
    }
}
