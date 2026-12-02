<?php

use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Others\KYC\Http\Controllers\DocumentController;
use Paymenter\Extensions\Others\KYC\Livewire\Index;

Route::group(['middleware' => ['web', 'auth']], function () {
    Route::get('/kyc', Index::class)->name('kyc.index');
    Route::get('/kyc/document/{document}', [DocumentController::class, 'show'])->name('kyc.document');
});
