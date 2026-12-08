<?php

namespace App\Support\Commerce;

use App\Enums\CommercialNotificationType;
use App\Models\CommercialNotification;
use App\Models\Order;
use App\Models\User;

class ManualOrderMailRecipients
{
    public function operations(): ?User
    {
        return $this->verifiedOperationsAddress(config('commercial_mail.manual_orders.operations_email'));
    }

    public function creator(Order $order): ?User
    {
        $creator = $order->createdByStaff()->first();

        return $creator !== null && $this->authorizedCreator($creator, $order) ? $creator : null;
    }

    public function deliveryRecipient(?User $audience): ?User
    {
        if ($audience === null) {
            return null;
        }

        $safeAddress = config('commercial_mail.manual_orders.safe_recipient');
        if (! app()->environment('production') && filled($safeAddress)) {
            // A malformed/unverified safety override blocks delivery; never fall back to real recipients.
            return $this->verifiedOperationsAddress($safeAddress);
        }

        return $audience;
    }

    public function canDeliver(CommercialNotification $notification): bool
    {
        $order = $notification->order;
        $audience = User::find($notification->payload['audience_user_id'] ?? null);
        $recipient = User::find($notification->payload['recipient_user_id'] ?? null);
        if ($order === null || ! $order->isManualPlacement() || $audience === null || $recipient === null
            || ! $recipient->hasVerifiedEmail()
            || strcasecmp($recipient->email, $notification->recipient_email) !== 0) {
            return false;
        }

        if (! app()->environment('production') && filled(config('commercial_mail.manual_orders.safe_recipient'))) {
            $safeRecipient = $this->verifiedOperationsAddress(config('commercial_mail.manual_orders.safe_recipient'));
            if ($safeRecipient === null || $safeRecipient->id !== $recipient->id) {
                // Safety configuration can change while a job is queued. Do not silently reroute snapshots.
                return false;
            }
        }

        $authorized = $notification->type === CommercialNotificationType::ManualOrderCreated
            ? $this->authorizedOperations($audience)
            : $this->authorizedCreator($audience, $order);

        return $authorized && ($recipient->id === $audience->id || $this->authorizedOperations($recipient));
    }

    private function verifiedOperationsAddress(mixed $email): ?User
    {
        if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        $user = User::query()->whereRaw('LOWER(email) = ?', [strtolower($email)])->first();

        return $user !== null && $this->authorizedOperations($user) ? $user : null;
    }

    private function authorizedOperations(User $user): bool
    {
        return $user->hasVerifiedEmail()
            && $user->hasAnyRole(['admin', 'super-admin'])
            && $user->canAny(['manual_placements.issue_invoice', 'manual_placements.release_credits']);
    }

    private function authorizedCreator(User $user, Order $order): bool
    {
        return $user->id === $order->created_by_user_id
            && $user->hasVerifiedEmail()
            && $user->hasAnyRole(['editor', 'admin', 'super-admin'])
            && $user->can('manual_placements.create');
    }
}
