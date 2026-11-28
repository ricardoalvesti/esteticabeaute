<?php

namespace App\Filament\Clinica\Resources\Lembretes\Pages;

use App\Filament\Clinica\Resources\Lembretes\LembreteResource;
use Filament\Resources\Pages\ListRecords;

class ListLembretes extends ListRecords
{
    protected static string $resource = LembreteResource::class;

    protected static ?string $title = 'Lembretes';
}
