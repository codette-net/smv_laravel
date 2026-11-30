<?php

namespace App\Console\Commands;

use App\Enums\CommercialNotificationStatus;
use App\Jobs\SendCommercialNotification;
use App\Models\CommercialNotification;
use Illuminate\Console\Command;

class DispatchPendingCommercialNotifications extends Command
{
    protected $signature = 'commercial-mail:dispatch-pending {--limit=100 : Maximum number of intents to enqueue}';

    protected $description = 'Enqueue pending and safely retryable commercial notification intents';

    public function handle(): int
    {
        $limit = max(1, min(1000, (int) $this->option('limit')));
        $staleBefore = now()->subMinutes(max(1, (int) config('commercial_mail.processing_timeout_minutes')));

        $notifications = CommercialNotification::query()
            ->where(function ($query) use ($staleBefore): void {
                $query->where('status', CommercialNotificationStatus::Pending->value)
                    ->orWhere(function ($query): void {
                        $query->where('status', CommercialNotificationStatus::RetryPending->value)
                            ->where(function ($query): void {
                                $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now());
                            });
                    })
                    ->orWhere(function ($query) use ($staleBefore): void {
                        $query->where('status', CommercialNotificationStatus::Processing->value)
                            ->where('last_attempt_at', '<=', $staleBefore);
                    });
            })
            ->orderBy('id')
            ->limit($limit)
            ->get(['id']);

        foreach ($notifications as $notification) {
            SendCommercialNotification::dispatch($notification->id)
                ->onQueue((string) config('commercial_mail.queue'));
        }

        $this->info("{$notifications->count()} commerciële mailtaak/taken ingepland.");

        return self::SUCCESS;
    }
}
