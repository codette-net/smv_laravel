<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationMode;
use App\Enums\ApplyClickType;
use App\Models\Vacancy;
use App\Support\Analytics\ExternalApplicationUrlBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OutboundApplyController extends Controller
{
    public function __invoke(Request $request, Vacancy $vacancy, ExternalApplicationUrlBuilder $urls): RedirectResponse
    {
        abort_unless(
            $vacancy->application_mode === ApplicationMode::External
            && Vacancy::query()->publiclyVisible()->whereKey($vacancy->getKey())->exists()
            && $vacancy->company()->publiclyVisible()->exists(),
            404,
        );

        $destination = $urls->build($vacancy);
        abort_if($destination === null, 404);

        if ($request->isMethod('GET')) {
            $vacancy->outboundApplyClicks()->create(['event_type' => ApplyClickType::External]);
        }

        return redirect()->away($destination, 302, ['Cache-Control' => 'no-store']);
    }
}
