<?php

namespace App\Filament\Resources\ManualPlacements\Pages;

use App\Actions\Orders\CreateOrder;
use App\Filament\Resources\ManualPlacements\ManualPlacementResource;
use App\Models\Company;
use App\Models\Package;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class CreateManualPlacement extends CreateRecord
{
    protected static string $resource = ManualPlacementResource::class;

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title('Handmatige bestelling aangemaakt')
            ->body('De bestelling staat bij Handmatige bestellingen. Een beheerder registreert de factuur en geeft de credits vrij. Je kunt alvast een vacature als concept voorbereiden.');
    }

    protected function handleRecordCreation(array $data): Model
    {
        $purchaser = User::query()->findOrFail($data['user_id']);
        $company = Company::query()->where('user_id', $purchaser->id)->findOrFail($data['company_id']);
        $package = Package::query()->findOrFail($data['package_id']);

        try {
            return app(CreateOrder::class)->executeManual(
                auth()->user(),
                $purchaser,
                $company,
                $package,
                (int) $data['quantity'],
                $data['internal_commercial_note'] ?? null,
            );
        } catch (InvalidArgumentException $exception) {
            $this->addError('data.package_id', $exception->getMessage());

            throw $exception;
        }
    }
}
