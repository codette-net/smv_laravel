<?php

namespace App\Http\Controllers;

use App\Enums\AdvertisingPackage;
use App\Enums\ContactPurpose;
use App\Http\Requests\ContactRequest;
use App\Mail\ContactAcknowledgmentMail;
use App\Mail\ContactRequestMail;
use App\Support\Commerce\PackageCatalogue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ContactController extends Controller
{
    public function store(ContactRequest $request, PackageCatalogue $catalogue): RedirectResponse
    {
        if ($request->isSpam()) {
            return to_route('contact')->with('contact_success', $this->successMessage());
        }

        $data = $request->validated();
        $purpose = ContactPurpose::from($data['purpose']);
        $package = isset($data['package'])
            ? AdvertisingPackage::tryFrom($data['package'])
            : null;

        try {
            Mail::to(config('contact.mail_to'))->send(new ContactRequestMail(
                contactName: $data['name'],
                contactEmail: $data['email'],
                purposeLabel: $purpose->getLabel(),
                packageLabel: $package === null ? null : $catalogue->find($package)?->name,
                company: $data['company'] ?? null,
                phone: $data['phone'] ?? null,
                messageBody: $data['message'],
            ));
        } catch (Throwable $exception) {
            report($exception);

            return to_route('contact')
                ->withInput($request->safe()->except(['website']))
                ->with('contact_error', 'Uw bericht kon op dit moment niet worden verzonden. Probeer het later opnieuw.');
        }

        $acknowledgmentKey = 'contact-acknowledgment:'.hash('sha256', implode('|', [
            mb_strtolower($data['email']),
            $data['purpose'],
            $data['message'],
        ]));

        if (Cache::add($acknowledgmentKey, true, now()->addMinutes((int) config('contact.acknowledgment_replay_minutes')))) {
            try {
                Mail::to($data['email'])->queue(
                    (new ContactAcknowledgmentMail($data['name']))
                        ->onQueue((string) config('commercial_mail.queue')),
                );
            } catch (Throwable $exception) {
                Cache::forget($acknowledgmentKey);
                report($exception);
            }
        }

        return to_route('contact')->with('contact_success', $this->successMessage());
    }

    private function successMessage(): string
    {
        return 'Bedankt voor uw bericht. We nemen zo spoedig mogelijk contact met u op.';
    }
}
