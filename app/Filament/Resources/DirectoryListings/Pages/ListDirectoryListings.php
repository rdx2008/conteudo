<?php

namespace App\Filament\Resources\DirectoryListings\Pages;

use App\Filament\Resources\DirectoryListings\DirectoryListingResource;
use Filament\Resources\Pages\ListRecords;

class ListDirectoryListings extends ListRecords
{
    protected static string $resource = DirectoryListingResource::class;
}
