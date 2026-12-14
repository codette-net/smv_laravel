<?php

namespace App\Filament\Resources\Vacancies\Actions;

use App\Actions\Vacancies\BulkPublishVacancies;
use App\Models\Vacancy;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class PublishSelectedVacanciesAction
{
    public static function make(): BulkAction
    {
        return BulkAction::make('publishSelected')
            ->label('Geselecteerde vacatures publiceren')
            ->icon('heroicon-o-check-circle')
            ->authorize(fn (): bool => Gate::allows('bulkPublish', Vacancy::class))
            ->requiresConfirmation()
            ->modalHeading('Geselecteerde vacatures publiceren')
            ->modalSubmitActionLabel('Geschikte vacatures publiceren')
            ->mountUsing(function (Collection $records, $livewire): void {
                $livewire->publicationPreflight = app(BulkPublishVacancies::class)->preflight(auth()->user(), $records->all());
            })
            ->modalContent(fn ($livewire) => view('filament.vacancies.publication-preflight', [
                'preflight' => $livewire->publicationPreflight,
            ]))
            ->fetchSelectedRecords(false)
            ->databaseTransaction(false)
            ->action(function ($livewire): void {
                $reviewed = collect($livewire->publicationPreflight['rows'] ?? []);
                $eligibleIds = $reviewed->whereNull('reason')->pluck('id')->all();
                $result = app(BulkPublishVacancies::class)->execute(auth()->user(), $eligibleIds);
                $blocked = $reviewed->whereNotNull('reason');
                $result['skipped'] += $blocked->count();
                $result['messages'] = [...$blocked->map(fn (array $row): string => "#{$row['id']}: {$row['reason']}")->all(), ...$result['messages']];
                $notification = Notification::make()
                    ->title("{$result['successful']} gepubliceerd · {$result['skipped']} overgeslagen · {$result['failed']} mislukt")
                    ->body(implode("\n", $result['messages']))
                    ->persistent();
                ($result['failed'] > 0 || $result['skipped'] > 0 ? $notification->warning() : $notification->success())->send();
                $livewire->resetTable();
                $livewire->publicationPreflight = [];
            })
            ->deselectRecordsAfterCompletion();
    }
}
