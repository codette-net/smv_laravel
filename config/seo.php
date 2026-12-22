<?php

return [
    'default_work_country' => env('SEO_DEFAULT_WORK_COUNTRY', 'NL'),

    // Exact locality names supported by the reviewed Dutch source samples.
    'work_country_localities' => [
        'NL' => [
            "'s-gravenhage", "'s gravenhage", "'s-hertogenbosch", 'alblasserdam', 'almere', 'amersfoort',
            'amsterdam', 'apeldoorn', 'bleiswijk', 'bodegraven', 'botlek rotterdam', 'breda',
            'capelle a/d ijssel', 'capelle aan den ijssel', 'de lier', 'de meern', 'den haag',
            'den hoorn', 'deurne', 'dordrecht', 'eindhoven', 'gorinchem', 'haarlem', 'hendrik-ido-ambacht',
            'hilversum', 'honselersdijk', 'hoofddorp', 'hoogeveen', 'huizen', 'katwijk aan zee',
            'lelystad', 'meerkerk', 'moerdijk', 'naaldwijk', 'nieuw-vennep', 'noordwijk', 'pijnacker',
            'rotterdam', 'sassenheim', 'schiedam', 'tilburg', 'utrecht', 'vlissingen', 'waalwijk',
            'zaandam', 'zeist', 'zoetermeer', 'zoeterwoude', 'zwolle',
        ],
    ],

    // Enable only when the saved mapping uses the provider's physical worksite city.
    // Orange Career can use the dedicated worksite fields while its mapping is reviewed.
    'feed_location_is_workplace' => ['vnom'],
];
