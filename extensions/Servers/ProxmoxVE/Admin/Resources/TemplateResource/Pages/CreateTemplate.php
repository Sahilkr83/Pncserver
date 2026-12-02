<?php

namespace Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\TemplateResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Paymenter\Extensions\Servers\ProxmoxVE\Admin\Resources\TemplateResource;

class CreateTemplate extends CreateRecord
{
    protected static string $resource = TemplateResource::class;
}
