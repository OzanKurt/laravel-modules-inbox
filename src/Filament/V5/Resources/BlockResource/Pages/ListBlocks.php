<?php

declare(strict_types=1);

namespace Kurt\Modules\Inbox\Filament\V5\Resources\BlockResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Kurt\Modules\Inbox\Filament\V5\Resources\BlockResource;

class ListBlocks extends ListRecords
{
    protected static string $resource = BlockResource::class;
}
