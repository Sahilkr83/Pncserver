<?php

namespace App\Admin\Resources\ResellerAccountResource\Pages;

use App\Admin\Resources\ResellerAccountResource;
use Filament\Resources\Pages\ListRecords;

class ListAccounts extends ListRecords
{
    protected static string $resource = ResellerAccountResource::class;
}
