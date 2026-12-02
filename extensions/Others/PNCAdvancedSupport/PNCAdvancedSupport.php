<?php
namespace Paymenter\Extensions\Others\PNCAdvancedSupport;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Others\PNCAdvancedSupport\Livewire\TicketCenter;
use Paymenter\Extensions\Others\PNCAdvancedSupport\Livewire\TicketConversation;
use Paymenter\Extensions\Others\PNCAdvancedSupport\Livewire\AdminTicketBoard;

#[ExtensionMeta(name: 'PNC Advanced Support', description: 'Modern customer and staff support ticket experience for PNC Servers.', version: '0.2.0', author: 'PNC Servers', url: '')]
class PNCAdvancedSupport extends Extension
{
    public function boot(): void
    {
        View::addNamespace('pncadvanced', __DIR__ . '/resources/views');
        Livewire::component('pncadvanced.ticket-center', TicketCenter::class);
        Livewire::component('pncadvanced.ticket-conversation', TicketConversation::class);
        Livewire::component('pncadvanced.admin-ticket-board', AdminTicketBoard::class);
        require __DIR__ . '/routes/web.php';
        Event::listen('navigation', fn () => [
            'name' => 'Support Center', 'route' => 'pncadvanced.tickets', 'icon' => 'ri-customer-service-2-line', 'separator' => true, 'children' => [],
        ]);
        Event::listen('permissions', fn () => [
            'admin.pncadvanced.view' => 'PNC Advanced Support: view tickets',
            'admin.pncadvanced.reply' => 'PNC Advanced Support: reply to tickets',
            'admin.pncadvanced.manage' => 'PNC Advanced Support: manage tickets',
        ]);
    }
    public function getConfig($values = []): array { return []; }
    public function installed(): void { \App\Helpers\ExtensionHelper::runMigrations('extensions/Others/PNCAdvancedSupport/database/migrations'); }
    public function upgraded($oldVersion = null): void { \App\Helpers\ExtensionHelper::runMigrations('extensions/Others/PNCAdvancedSupport/database/migrations'); }
    public function uninstalled(): void { /* Keep support metadata and ticket history safely. */ }
}
