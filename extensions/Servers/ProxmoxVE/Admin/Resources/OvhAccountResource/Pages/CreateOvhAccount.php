<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\OvhAccountResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\OvhAccountResource;

class CreateOvhAccount extends CreateRecord
{
    protected static string $resource = OvhAccountResource::class;
}
