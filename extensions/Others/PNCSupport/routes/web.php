<?php

use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Others\PNCSupport\Http\Controllers\AttachmentController;
use Paymenter\Extensions\Others\PNCSupport\Livewire\Customer\Create;
use Paymenter\Extensions\Others\PNCSupport\Livewire\Customer\Index;
use Paymenter\Extensions\Others\PNCSupport\Livewire\Customer\Show;

Route::middleware(['web', 'auth'])->prefix('support')->group(function () {
    Route::get('/', Index::class)->name('pncsupport.index');
    Route::get('/create', Create::class)->name('pncsupport.create');
    Route::get('/attachments/{uuid}', [AttachmentController::class, 'show'])->name('pncsupport.attachments.show');
    Route::get('/{ticket}', Show::class)->whereNumber('ticket')->name('pncsupport.show');
});
