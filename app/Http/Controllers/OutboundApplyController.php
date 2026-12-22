<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationMode;
use App\Models\Vacancy;
use Illuminate\Http\RedirectResponse;

class OutboundApplyController extends Controller
{
    public function __invoke(Vacancy $vacancy): RedirectResponse
    {
        abort_unless(
            $vacancy->application_mode === ApplicationMode::External
            && Vacancy::query()->publiclyVisible()->whereKey($vacancy->getKey())->exists()
            && $vacancy->company()->publiclyVisible()->exists()
            && $vacancy->hasExternalApplicationDestination(),
            404,
        );

        $vacancy->outboundApplyClicks()->create();

        return redirect()->away($vacancy->application_url);
    }
}
