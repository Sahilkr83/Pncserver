<?php

use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Servers\HostPanel\Http\AlertController;
use Paymenter\Extensions\Servers\HostPanel\Http\DownloadController;
use Paymenter\Extensions\Servers\HostPanel\Livewire\Service\Index;

Route::get('/hostpanel/services/{service}', Index::class)
    ->middleware(['web', 'auth'])
    ->name('hostpanel.services.index');

Route::get('/hostpanel/services/{service}/backups/{name}', [DownloadController::class, 'backup'])
    ->middleware(['web', 'auth', 'throttle:20,1'])
    ->where('name', 'backup-[0-9]{8}-[0-9]{6}\.tar\.gz(\.enc)?')
    ->name('hostpanel.backups.download');

Route::get('/hostpanel/services/{service}/databases/{name}/export', [DownloadController::class, 'database'])
    ->middleware(['web', 'auth', 'throttle:6,1'])
    ->where('name', 'hp[0-9]{1,9}_[a-z0-9_]{1,40}')
    ->name('hostpanel.databases.export');

Route::get('/hostpanel/services/{service}/logs/{source}/{name}', [DownloadController::class, 'log'])
    ->middleware(['web', 'auth', 'throttle:20,1'])
    ->where('source', 'web|home')
    ->where('name', '[A-Za-z0-9._-]{1,140}\.log(\.[0-9]{1,2})?')
    ->name('hostpanel.logs.download');

// Called by GitHub / GitLab etc. No login: the secret is part of the URL (stored hashed on the server).
Route::post('/hostpanel/hooks/{service}/{repo}/{token}', [DownloadController::class, 'hook'])
    ->middleware(['throttle:20,1'])
    ->where('repo', '[a-f0-9]{8}')
    ->where('token', '[A-Za-z0-9_-]{20,64}')
    ->name('hostpanel.git.hook');

// The hosting agent's alert webhook (secret in the URL, configured on the server settings).
Route::post('/hostpanel/alerts/{server}/{secret}', [AlertController::class, 'receive'])
    ->middleware(['throttle:120,1'])
    ->where('server', '[0-9]{1,9}')
    ->where('secret', '[A-Za-z0-9_-]{20,128}')
    ->name('hostpanel.alerts');
