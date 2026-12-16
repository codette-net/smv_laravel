<?php

namespace App\Imports;

use App\Imports\Data\SourcePayload;
use App\Imports\Exceptions\InvalidSourceException;
use App\Imports\Joobs\JoobsFeedContract;
use App\Imports\Legacy\SelectedLegacyVacancyMigration;
use App\Models\ImportSource;

class SourceContractValidator
{
    public function validate(ImportSource $source, SourcePayload $payload): void
    {
        $contract = data_get($source->configuration, 'source_contract');

        if ($contract === SelectedLegacyVacancyMigration::CONTRACT || $source->slug === SelectedLegacyVacancyMigration::SOURCE_SLUG
            || ($source->exists && ($source->vacancies()->withTrashed()->where('source_product_code', SelectedLegacyVacancyMigration::CONTRACT)->exists()
                || $source->imports()->withTrashed()->where('mapping->ticket', 'SMV-073A')->exists()))) {
            throw new InvalidSourceException('Selected legacy vacancies require the dedicated gated SMV-073A CLI; recurring synchronization is forbidden.');
        }

        if ($contract === null) {
            return;
        }

        match ($contract) {
            JoobsFeedContract::FEED_VERSION => app(JoobsFeedContract::class)->inspect($payload),
            default => throw new InvalidSourceException("The configured source contract [{$contract}] is not supported."),
        };
    }
}
