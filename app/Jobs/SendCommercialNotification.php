<?php

namespace App\Jobs;

use App\Enums\CommercialNotificationStatus;
use App\Enums\CommercialNotificationType;
use App\Mail\ApplicationReceivedConfirmationMail;
use App\Mail\EmployerNewApplicationMail;
use App\Mail\ManualOrderOperationalMail;
use App\Mail\OrderConfirmationMail;
use App\Mail\PaymentConfirmationMail;
use App\Mail\RefundConfirmationMail;
use App\Mail\VacancyPublicationConfirmationMail;
use App\Mail\VacancySubmissionConfirmationMail;
use App\Models\CommercialNotification;
use App\Support\Commerce\ManualOrderMailRecipients;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendCommercialNotification implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $uniqueFor = 900;

    public int $tries;

    public function __construct(public readonly int $commercialNotificationId)
    {
        $this->tries = max(1, (int) config('commercial_mail.max_attempts'));
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->commercialNotificationId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        $delay = max(1, (int) config('commercial_mail.retry_delay_seconds'));

        return [$delay, $delay * 3, $delay * 12];
    }

    public function handle(): void
    {
        $notification = DB::transaction(function (): ?CommercialNotification {
            $notification = CommercialNotification::query()
                ->lockForUpdate()
                ->find($this->commercialNotificationId);

            if ($notification === null || in_array($notification->status, [
                CommercialNotificationStatus::Sent,
                CommercialNotificationStatus::PermanentlyFailed,
            ], true)) {
                return null;
            }

            $staleBefore = now()->subMinutes(max(1, (int) config('commercial_mail.processing_timeout_minutes')));
            if ($notification->status === CommercialNotificationStatus::Processing
                && $notification->last_attempt_at?->isAfter($staleBefore)) {
                return null;
            }

            $notification->update([
                'status' => CommercialNotificationStatus::Processing,
                'attempt_count' => $notification->attempt_count + 1,
                'last_attempt_at' => now(),
                'next_attempt_at' => null,
                'failure_category' => null,
                'failure_message' => null,
            ]);

            return $notification->fresh();
        });

        if ($notification === null) {
            return;
        }

        if (in_array($notification->type, [CommercialNotificationType::ManualOrderCreated, CommercialNotificationType::ManualCreditsReleased], true)
            && ! app(ManualOrderMailRecipients::class)->canDeliver($notification)) {
            $notification->update([
                'status' => CommercialNotificationStatus::PermanentlyFailed,
                'failure_category' => 'recipient_not_authorized',
                'failure_message' => 'De vastgelegde ontvanger is niet langer geverifieerd of bevoegd.',
            ]);

            return;
        }

        try {
            $mailable = match ($notification->type) {
                CommercialNotificationType::ManualOrderCreated, CommercialNotificationType::ManualCreditsReleased => new ManualOrderOperationalMail($notification),
                CommercialNotificationType::OrderConfirmation => new OrderConfirmationMail($notification),
                CommercialNotificationType::PaymentConfirmation => new PaymentConfirmationMail($notification),
                CommercialNotificationType::VacancySubmissionConfirmation => new VacancySubmissionConfirmationMail($notification),
                CommercialNotificationType::VacancyPublicationConfirmation => new VacancyPublicationConfirmationMail($notification),
                CommercialNotificationType::RefundConfirmation => new RefundConfirmationMail($notification),
                CommercialNotificationType::ApplicationReceivedConfirmation => new ApplicationReceivedConfirmationMail($notification),
                CommercialNotificationType::EmployerNewApplication => new EmployerNewApplicationMail($notification),
            };

            Mail::to($notification->recipient_email)->send($mailable);

            $notification->update([
                'status' => CommercialNotificationStatus::Sent,
                'sent_at' => now(),
                'next_attempt_at' => null,
            ]);
        } catch (Throwable $exception) {
            $notification->update([
                'status' => CommercialNotificationStatus::RetryPending,
                'next_attempt_at' => now()->addSeconds(max(1, (int) config('commercial_mail.retry_delay_seconds'))),
                'failure_category' => 'transport_failure',
                'failure_message' => 'De mailtransportpoging is mislukt; veilig opnieuw proberen is mogelijk.',
            ]);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        CommercialNotification::query()
            ->whereKey($this->commercialNotificationId)
            ->where('status', '!=', CommercialNotificationStatus::Sent->value)
            ->update([
                'status' => CommercialNotificationStatus::PermanentlyFailed,
                'failure_category' => 'retry_exhausted',
                'failure_message' => 'Alle geconfigureerde verzendpogingen zijn mislukt.',
                'next_attempt_at' => null,
            ]);
    }
}
