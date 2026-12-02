<?php
use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Others\PNCAdvancedSupport\Livewire\TicketCenter;
use Paymenter\Extensions\Others\PNCAdvancedSupport\Livewire\TicketConversation;

Route::middleware(['web','auth'])->group(function () {
    Route::get('/support-center', TicketCenter::class)->name('pncadvanced.tickets');
    Route::get('/support-center/{ticket}', TicketConversation::class)->whereNumber('ticket')->name('pncadvanced.ticket');
});

Route::middleware(['web','auth'])->get('/support-admin', AdminTicketBoard::class)->name('pncadvanced.admin');
