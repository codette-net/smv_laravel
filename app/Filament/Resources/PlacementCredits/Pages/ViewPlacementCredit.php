<?php

namespace App\Filament\Resources\PlacementCredits\Pages;

use App\Filament\Resources\PlacementCredits\PlacementCreditResource;
use Filament\Resources\Pages\ViewRecord;

class ViewPlacementCredit extends ViewRecord
{
    protected static string $resource = PlacementCreditResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->record->loadMissing(['order.payments', 'events']);
    }
}
