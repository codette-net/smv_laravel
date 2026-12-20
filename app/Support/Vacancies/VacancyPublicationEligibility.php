<?php

namespace App\Support\Vacancies;

use App\Enums\CompanyStatus;
use App\Enums\PlacementCreditStatus;
use App\Enums\VacancyStatus;
use App\Imports\Legacy\SelectedLegacyVacancyMigration;
use App\Models\PlacementCredit;
use App\Models\Vacancy;

class VacancyPublicationEligibility
{
    public const EDITOR_BLOCKED_MESSAGE = 'Deze vacature kan worden gepubliceerd zodra een vrijgegeven credit van dit bedrijf is gekoppeld.';

    public const MANUAL_DRAFT_GUIDANCE = 'Je kunt deze vacature alvast als concept opslaan. Publiceren kan zodra een beheerder de credits heeft vrijgegeven en een geldige credit aan deze vacature is gekoppeld.';

    public const MANUAL_ELIGIBLE_GUIDANCE = 'Er is een geldige credit gekoppeld. Deze vacature kan nu worden gepubliceerd.';

    public function publicationGuidance(?Vacancy $vacancy): string
    {
        if ($vacancy === null) {
            return self::MANUAL_DRAFT_GUIDANCE;
        }

        if ($vacancy->status === VacancyStatus::Active) {
            return 'Deze vacature staat op Gepubliceerd. Gewone inhoudswijzigingen behouden de status en verbruiken geen extra credit. Bedrijfsstatus, einddatums en bestaande rechten blijven de beschikbaarheid bepalen.';
        }

        if (SelectedLegacyVacancyMigration::isDraftFirst($vacancy)) {
            return 'Eenmalige legacyvacature: bewerk het concept en laat een beheerder bedrijf en publicatie per vacature goedkeuren. Een nieuw betaald credit is niet nodig.';
        }

        if ($vacancy->import_source_id !== null) {
            return 'Beheer de publicatie volgens het goedgekeurde publicatiebeleid van de importbron.';
        }

        if ($vacancy->status === VacancyStatus::Pending && $vacancy->placement_package === null) {
            return 'Beoordeel de door de werkgever ingediende vacature en de bedrijfsstatus voordat je publiceert.';
        }

        return $this->hasEligibleCredit($vacancy)
            ? self::MANUAL_ELIGIBLE_GUIDANCE
            : self::MANUAL_DRAFT_GUIDANCE;
    }

    public function hasEligibleCredit(Vacancy $vacancy): bool
    {
        $credits = PlacementCredit::query()
            ->where('vacancy_id', $vacancy->id)
            ->where('company_id', $vacancy->company_id)
            ->whereNull('reversed_at')
            ->whereNull('review_required_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>=', now()));

        if ($vacancy->placement_package !== null) {
            $credits->where('product_code', $vacancy->placement_package->value);
        }

        return $credits->exists()
            && ! $vacancy->is_filled
            && $vacancy->company()->where('status', CompanyStatus::Active)->exists();
    }

    public function creditSummary(Vacancy $vacancy): string
    {
        if (SelectedLegacyVacancyMigration::isDraftFirst($vacancy)) {
            return 'Eenmalige legacyvacature: bewerk het concept en laat een beheerder bedrijf en publicatie per vacature goedkeuren. Een nieuw betaald credit is niet nodig.';
        }

        if ($vacancy->import_source_id !== null) {
            return 'Importvacature: creditkoppeling verloopt via het goedgekeurde importbeleid.';
        }

        if ($vacancy->status === VacancyStatus::Pending && $vacancy->placement_package === null) {
            return 'Werkgeversvacature ter beoordeling. Een betaald credit is hiervoor niet vereist.';
        }

        if ($vacancy->status !== VacancyStatus::Draft && $vacancy->placement_package === null && ! $vacancy->placementCredits()->exists()) {
            return 'Voor deze moderatievacature is geen betaald credit vereist.';
        }

        $credit = $vacancy->placementCredits()->latest('id')->first();

        if ($credit === null) {
            return 'Geen credit gekoppeld. Sla deze vacature op als concept. Na factuurregistratie en vrijgave kan Sales een bedrijfscredit koppelen.';
        }

        return match ($credit->status()) {
            PlacementCreditStatus::RequiresReview => 'Credit niet beschikbaar: handmatige controle is vereist voordat publicatie kan doorgaan.',
            PlacementCreditStatus::Reversed => 'Credit niet beschikbaar: het credit is teruggedraaid.',
            PlacementCreditStatus::Expired => 'Credit niet beschikbaar: het credit is verlopen.',
            PlacementCreditStatus::Active => $vacancy->status === VacancyStatus::Active
                ? 'Credit actief, vacature gepubliceerd.'
                : 'Credit actief, vacature staat nog niet op gepubliceerd.',
            PlacementCreditStatus::Available => 'Geen geldig credit gekoppeld aan deze vacature.',
            PlacementCreditStatus::Scheduled => 'Credit gekoppeld. De publicatie is ingepland; het credit wordt op de ingangsdatum actief.',
            PlacementCreditStatus::Allocated => $this->hasEligibleCredit($vacancy)
                ? 'Credit gekoppeld, vacature nog concept. Je kunt deze vacature nu direct publiceren.'
                : 'Credit gekoppeld, maar publicatie is geblokkeerd. Controleer de bedrijfsstatus, vacaturestatus en pakketmatch.',
        };
    }

    public function canEditorPublish(Vacancy $vacancy, ?VacancyStatus $previousStatus = null): bool
    {
        if ($vacancy->import_source_id !== null) {
            $source = $vacancy->importSource;

            return $source !== null
                && $source->isApprovedForAutomaticRun()
                && $source->publishesNewVacanciesAutomatically();
        }

        if ($previousStatus === VacancyStatus::Pending && $vacancy->placement_package === null) {
            return true;
        }

        return $this->hasEligibleCredit($vacancy);
    }

    public function editorBlockMessage(?Vacancy $vacancy): string
    {
        if ($vacancy?->import_source_id !== null) {
            return 'Deze vacature kan alleen worden gepubliceerd volgens het goedgekeurde publicatiebeleid van de importbron.';
        }

        return self::EDITOR_BLOCKED_MESSAGE;
    }
}
