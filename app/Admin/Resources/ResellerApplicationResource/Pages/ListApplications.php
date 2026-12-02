<?php

namespace App\Admin\Resources\ResellerApplicationResource\Pages;

use App\Admin\Resources\ResellerApplicationResource;
use Filament\Resources\Pages\ListRecords;

class ListApplications extends ListRecords
{
    protected static string $resource = ResellerApplicationResource::class;
}
