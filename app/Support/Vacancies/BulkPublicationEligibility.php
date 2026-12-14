<?php

namespace App\Support\Vacancies;

use App\Enums\ApplicationMode;
use App\Enums\CompanyStatus;
use App\Enums\ManualPlacementStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Models\Vacancy;
use App\Rules\MeaningfulVacancyDescription;
use Illuminate\Support\Facades\Validator;

class BulkPublicationEligibility
{
    public function reason(Vacancy $vacancy): ?string
    {
        if ($vacancy->trashed()) {
            return 'De vacature is verwijderd.';
        }

        if (! in_array($vacancy->status, [VacancyStatus::Draft, VacancyStatus::Pending], true)) {
            return 'Alleen concepten en vacatures in afwachting kunnen worden gepubliceerd.';
        }

        if ($vacancy->is_filled || $vacancy->deadline_at?->lte(now()) || $vacancy->expires_at?->lte(now())) {
            return 'De vacature is vervuld, verlopen of de sollicitatiedeadline is verstreken.';
        }

        if ($vacancy->published_at?->isFuture()) {
            return 'De vacature is ingepland. Beheer de geplande publicatie afzonderlijk.';
        }

        if ($vacancy->company?->status !== CompanyStatus::Active) {
            return 'Het bedrijf ontbreekt of is nog niet goedgekeurd.';
        }

        if ($vacancy->missing_since !== null || $vacancy->source_offlined_at !== null) {
            return 'De vacature ontbreekt in de bron of is door de bron offline gehaald.';
        }

        if ($vacancy->import_source_id !== null || $vacancy->source !== VacancySource::Manual) {
            if ($vacancy->source !== VacancySource::Import || $vacancy->importSource === null || ! $vacancy->importSource->is_active) {
                return 'Een actieve, gekoppelde importbron is vereist.';
            }

            if (blank($vacancy->source_reference) || mb_strlen($vacancy->source_reference) > 255) {
                return 'De bronreferentie ontbreekt of is ongeldig.';
            }

            if ($vacancy->placement_package !== null || $vacancy->placementCredits->isNotEmpty()) {
                return 'Een importvacature mag geen handmatig commercieel plaatsingsrecht gebruiken.';
            }
        } elseif ($vacancy->status === VacancyStatus::Draft || $vacancy->placement_package !== null || $vacancy->placementCredits->isNotEmpty()) {
            if ($vacancy->placementCredits->count() !== 1) {
                return VacancyPublicationEligibility::EDITOR_BLOCKED_MESSAGE;
            }
            $credit = $vacancy->placementCredits->first();

            if ($credit->review_required_at !== null) {
                return 'Het gekoppelde plaatsingsrecht vereist eerst handmatige controle.';
            }
            if ($credit->reversed_at !== null) {
                return 'Het gekoppelde plaatsingsrecht is ingetrokken.';
            }
            if ($credit->expires_at?->lte(now())) {
                return 'Het gekoppelde plaatsingsrecht is verlopen.';
            }

            // Reuse the existing Company/package check, then reject malformed or unreleased grants.
            if (! app(VacancyPublicationEligibility::class)->hasEligibleCredit($vacancy)
                || $credit->allocated_at === null
                || $credit->granted_at === null
                || $credit->duration_days_snapshot < 1
                || $credit->expires_at?->lte(now())
                || ($credit->activated_at === null && $vacancy->published_at?->copy()->addDays($credit->duration_days_snapshot)->lte(now()))
                || $credit->order === null
                || $credit->order->company_id !== $vacancy->company_id
                || ($credit->order->channel === OrderChannel::Stripe && $credit->order->status !== OrderStatus::Paid)
                || ($credit->order->channel === OrderChannel::ManualInvoice
                    && ($credit->order->invoice_issued_at === null
                        || $credit->order->placement_credits_released_at === null
                        || $credit->order->external_invoice_reference === null
                        || ! in_array($credit->order->manual_placement_status, [ManualPlacementStatus::InvoiceIssued, ManualPlacementStatus::PaymentRecorded], true)))) {
                return VacancyPublicationEligibility::EDITOR_BLOCKED_MESSAGE;
            }
        }

        $validator = Validator::make($vacancy->attributesToArray(), [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', new MeaningfulVacancyDescription],
            'location' => ['required', 'string', 'max:255'],
            'application_mode' => ['required', 'in:internal,email,external'],
            'application_email' => ['nullable', 'required_if:application_mode,email', 'email:rfc', 'max:255'],
            'application_url' => ['nullable', 'required_if:application_mode,external', 'url:http,https', 'max:2048'],
            'salary_min' => ['nullable', 'integer', 'min:1'],
            'salary_max' => ['nullable', 'integer', 'min:1', ...($vacancy->salary_min !== null ? ['gte:salary_min'] : [])],
            'rate_min' => ['nullable', 'integer', 'min:1'],
            'rate_max' => ['nullable', 'integer', 'min:1', ...($vacancy->rate_min !== null ? ['gte:rate_min'] : [])],
        ], [
            'required' => ':attribute ontbreekt.',
            'required_if' => ':attribute ontbreekt.',
        ], [
            'title' => 'Functietitel', 'description' => 'Vacaturebeschrijving', 'location' => 'Locatie',
            'application_mode' => 'Sollicitatiemethode', 'application_email' => 'Sollicitatie-e-mailadres', 'application_url' => 'Sollicitatielink',
            'salary_min' => 'Minimumsalaris', 'salary_max' => 'Maximumsalaris', 'rate_min' => 'Minimumtarief', 'rate_max' => 'Maximumtarief',
        ]);

        if ($validator->fails()) {
            return $validator->errors()->first();
        }

        if ($vacancy->application_mode === ApplicationMode::External
            && (parse_url($vacancy->application_url, PHP_URL_USER) !== null || parse_url($vacancy->application_url, PHP_URL_PASS) !== null)) {
            return 'De sollicitatielink mag geen inloggegevens bevatten.';
        }

        return null;
    }
}
