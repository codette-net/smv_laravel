<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationMode;
use App\Enums\ApplyClickType;
use App\Models\Vacancy;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class EmailApplyController extends Controller
{
    public function __invoke(Request $request, Vacancy $vacancy): Response
    {
        abort_unless(
            $vacancy->application_mode === ApplicationMode::Email
            && Vacancy::query()->publiclyVisible()->whereKey($vacancy->getKey())->exists()
            && $vacancy->company()->publiclyVisible()->exists()
            && $vacancy->hasEmailApplicationDestination(),
            404,
        );

        $at = strrpos($vacancy->application_email, '@');
        $recipient = rawurlencode(substr($vacancy->application_email, 0, $at))
            .substr($vacancy->application_email, $at);
        $title = preg_replace('/[\p{Cc}\p{Zl}\p{Zp}]+/u', ' ', $vacancy->title);
        $subject = rawurlencode("Sollicitatie: {$title} (SMV-{$vacancy->getKey()})");
        $mailto = "mailto:{$recipient}?subject={$subject}";

        if ($request->isMethod('GET')) {
            $vacancy->outboundApplyClicks()->create(['event_type' => ApplyClickType::Email]);
        }

        return response()->view('applications.email', compact('vacancy', 'mailto'), headers: [
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
