<?php

namespace Paymenter\Extensions\Others\PNCSupport;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Models\Ticket;
use App\Models\TicketMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Others\PNCSupport\Jobs\ProcessSupportAutomation;
use Paymenter\Extensions\Others\PNCSupport\Livewire\Customer\Create;
use Paymenter\Extensions\Others\PNCSupport\Livewire\Customer\Index;
use Paymenter\Extensions\Others\PNCSupport\Livewire\Customer\Show;
use Paymenter\Extensions\Others\PNCSupport\Services\Installer;
use Paymenter\Extensions\Others\PNCSupport\Services\Schema;
use Paymenter\Extensions\Others\PNCSupport\Services\Settings;
use Paymenter\Extensions\Others\PNCSupport\Services\TicketSync;

#[ExtensionMeta(
    name: 'PNC Advanced Support System',
    description: 'Advanced ticket management for PNC Servers: customer portal at /support, staff ticket dashboard, internal notes, departments, tags, saved replies, SLA and automation, ratings, analytics. Runs alongside the native ticket system.',
    version: '0.3.0',
    author: 'PNC Servers',
    url: '',
)]
class PNCSupport extends Extension
{
    /**
     * Registration only. Runs on every request, so: no database access, no HTTP.
     * (The model hooks below only run their queries when a ticket is actually saved.)
     */
    public function boot()
    {
        View::addNamespace('pncsupport', __DIR__ . '/resources/views');

        require __DIR__ . '/routes/web.php';

        Livewire::component('pncsupport.customer.index', Index::class);
        Livewire::component('pncsupport.customer.create', Create::class);
        Livewire::component('pncsupport.customer.show', Show::class);

        Event::listen('permissions', fn () => self::permissions());

        // SLA alerts, escalation, reminders, auto-close. Needs Paymenter's normal cron + queue worker.
        Schedule::job(new ProcessSupportAutomation)->everyFiveMinutes()->withoutOverlapping();

        // Keep PNC data in step with native tickets, whoever changes them.
        // Every hook is wrapped: it can never break a native ticket action.
        Ticket::created(fn (Ticket $ticket) => TicketSync::safe(fn () => TicketSync::ensureMeta($ticket, fresh: true)));
        Ticket::updated(fn (Ticket $ticket) => TicketSync::safe(fn () => TicketSync::onTicketUpdated($ticket)));
        TicketMessage::created(fn (TicketMessage $message) => TicketSync::safe(fn () => TicketSync::onMessageCreated($message)));
    }

    /**
     * Permissions shown in Admin > Roles.
     */
    public static function permissions(): array
    {
        return [
            'admin.pncsupport.tickets.view' => 'PNC Support: view tickets',
            'admin.pncsupport.tickets.reply' => 'PNC Support: reply to tickets',
            'admin.pncsupport.tickets.assign' => 'PNC Support: assign and transfer tickets',
            'admin.pncsupport.notes.view' => 'PNC Support: view internal notes',
            'admin.pncsupport.departments.manage' => 'PNC Support: manage departments',
            'admin.pncsupport.statuses.manage' => 'PNC Support: manage statuses and priorities',
            'admin.pncsupport.sla.manage' => 'PNC Support: manage SLA policies',
            'admin.pncsupport.replies.manage' => 'PNC Support: manage saved replies',
            'admin.pncsupport.tags.manage' => 'PNC Support: manage tags',
            'admin.pncsupport.settings.manage' => 'PNC Support: manage settings and import',
            'admin.pncsupport.analytics.view' => 'PNC Support: view analytics',
        ];
    }

    public function getConfig($values = []): array
    {
        return [
            [
                'name' => 'max_file_mb',
                'type' => 'number',
                'label' => 'Maximum attachment size (MB)',
                'description' => 'Per file. 1 to 100. Default 10. Your PHP upload_max_filesize and post_max_size must be at least this large.',
                'min_value' => 1,
                'default' => '10',
                'validation' => 'nullable|integer|min:1|max:100',
            ],
            [
                'name' => 'max_files',
                'type' => 'number',
                'label' => 'Maximum attachments per message',
                'description' => '1 to 20. Default 5.',
                'min_value' => 1,
                'default' => '5',
                'validation' => 'nullable|integer|min:1|max:20',
            ],
            [
                'name' => 'allowed_extensions',
                'type' => 'text',
                'label' => 'Allowed attachment types',
                'description' => 'Comma-separated file extensions. Executables, scripts, HTML and SVG are always refused, even if listed here.',
                'default' => Settings::DEFAULT_EXTENSIONS,
            ],
            [
                'name' => 'auto_assign_enabled',
                'type' => 'checkbox',
                'label' => 'Enable automatic assignment',
                'description' => 'Uses each department\'s own rule (Departments > Auto-assignment).',
                'default' => true,
            ],
            [
                'name' => 'reminder_hours',
                'type' => 'number',
                'label' => 'Remind customers after (hours)',
                'description' => 'E-mail a customer once when a ticket has waited this long for their answer. 0 = off.',
                'min_value' => 0,
                'default' => '0',
                'validation' => 'nullable|integer|min:0|max:1440',
            ],
            [
                'name' => 'auto_close_days',
                'type' => 'number',
                'label' => 'Auto-close unanswered tickets after (days)',
                'description' => 'Closes tickets that waited this long for the customer. 0 = off.',
                'min_value' => 0,
                'default' => '0',
                'validation' => 'nullable|integer|min:0|max:365',
            ],
            [
                'name' => 'auto_close_resolved_days',
                'type' => 'number',
                'label' => 'Auto-close resolved tickets after (days)',
                'description' => '0 = off.',
                'min_value' => 0,
                'default' => '0',
                'validation' => 'nullable|integer|min:0|max:365',
            ],
            [
                'name' => 'notify_staff_email',
                'type' => 'checkbox',
                'label' => 'E-mail staff about new tickets, replies, assignments and SLA alerts',
                'default' => true,
            ],
            [
                'name' => 'notify_staff_panel',
                'type' => 'checkbox',
                'label' => 'Also send in-panel notifications to staff (if the admin panel supports it)',
                'default' => true,
            ],
            [
                'name' => 'notify_customer_status',
                'type' => 'checkbox',
                'label' => 'E-mail customers when staff change status, resolve or reopen a ticket',
                'default' => true,
            ],
            [
                'name' => 'notify_customer_created',
                'type' => 'checkbox',
                'label' => 'E-mail customers a confirmation when they open a ticket',
                'description' => 'Leave off if Paymenter already sends one.',
                'default' => false,
            ],
            [
                'name' => 'discord_webhook_url',
                'type' => 'text',
                'label' => 'Discord webhook URL',
                'description' => 'Optional. Receives urgent tickets, SLA overdue and escalations. Must start with https://.',
            ],
            [
                'name' => 'discord_notify_all',
                'type' => 'checkbox',
                'label' => 'Send every new ticket to Discord (not only urgent ones)',
                'default' => false,
            ],
            [
                'name' => 'allow_rerating',
                'type' => 'checkbox',
                'label' => 'Let customers change their rating',
                'default' => false,
            ],
            [
                'name' => 'accent_color',
                'type' => 'text',
                'label' => 'Accent color (customer portal)',
                'description' => 'Hex color, default #0066FF.',
                'default' => '#0066FF',
                'validation' => 'nullable|regex:/^#[0-9a-fA-F]{6}$/',
            ],
            [
                'name' => 'customer_can_close',
                'type' => 'checkbox',
                'label' => 'Customers can close their own tickets',
                'default' => true,
            ],
            [
                'name' => 'customer_can_reopen',
                'type' => 'checkbox',
                'label' => 'Customers can reopen closed tickets',
                'default' => true,
            ],
        ];
    }

    /**
     * Additive only: creates pncsupport_* tables and default rows. Native tickets are not touched.
     */
    public function installed()
    {
        if (Schema::migrate()) {
            Installer::seed();
        }
    }

    public function upgraded($oldVersion = null)
    {
        if (Schema::migrate()) {
            Installer::seed();
        }
    }

    /**
     * Deliberately keeps every pncsupport_* table and all native tickets.
     * See README "Uninstall" for the manual, destructive cleanup.
     */
    public function uninstalled() {}
}
