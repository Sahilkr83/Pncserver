<?php

use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Servers\ProxTree\Livewire\Service\Index;

Route::get('/proxtree/services/{service}', Index::class)
    ->middleware(['web', 'auth'])
    ->name('proxtree.services.index');
