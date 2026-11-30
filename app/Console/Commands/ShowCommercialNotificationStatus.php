<?php

namespace App\Console\Commands;

use App\Enums\CommercialNotificationStatus;
use App\Models\CommercialNotification;
use Illuminate\Console\Command;

class ShowCommercialNotificationStatus extends Command
{
    protected $signature = 'commercial-mail:status {--failed : Show the most recent failed or retryable intents}';

    protected $description = 'Show operational delivery state for commercial notifications';

    public function handle(): int
    {
        $counts = CommercialNotification::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $this->table(['Status', 'Aantal'], collect(CommercialNotificationStatus::cases())
            ->map(fn (CommercialNotificationStatus $status): array => [
                $status->label(),
                (int) ($counts[$status->value] ?? 0),
            ])->all());

        if ($this->option('failed')) {
            $rows = CommercialNotification::query()
                ->with('order:id,order_number')
                ->whereIn('status', [
                    CommercialNotificationStatus::RetryPending->value,
                    CommercialNotificationStatus::PermanentlyFailed->value,
                ])
                ->latest('last_attempt_at')
                ->limit(25)
                ->get()
                ->map(fn (CommercialNotification $notification): array => [
                    $notification->id,
                    $notification->order?->order_number,
                    $notification->type->label(),
                    $notification->status->label(),
                    $notification->attempt_count,
                    $notification->failure_category,
                    $notification->last_attempt_at?->toDateTimeString(),
                ])->all();

            $this->table(
                ['ID', 'Bestelling', 'Type', 'Status', 'Pogingen', 'Categorie', 'Laatste poging'],
                $rows,
            );
        }

        return self::SUCCESS;
    }
}
