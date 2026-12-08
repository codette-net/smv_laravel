<?php

namespace App\Filament\Resources\ManualPlacements\Pages;

use App\Filament\Resources\ManualPlacements\ManualPlacementResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListManualPlacements extends ListRecords
{
    protected static string $resource = ManualPlacementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Nieuwe handmatige bestelling')
                ->modal(false)
                ->url(fn (): string => ManualPlacementResource::getUrl('create'))
                ->authorize(fn (): bool => ManualPlacementResource::canCreate()),
        ];
    }
}
