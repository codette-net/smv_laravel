<?php

return [
    'boolean' => 'Het veld :attribute moet ja of nee zijn.',
    'confirmed' => 'De bevestiging van :attribute komt niet overeen.',
    'email' => 'Vul een geldig :attribute in.',
    'enum' => 'De gekozen waarde voor :attribute is ongeldig.',
    'max' => [
        'numeric' => ':Attribute mag niet groter zijn dan :max.',
        'string' => ':Attribute mag niet meer dan :max tekens bevatten.',
    ],
    'min' => [
        'numeric' => ':Attribute moet minimaal :min zijn.',
        'string' => ':Attribute moet minimaal :min tekens bevatten.',
    ],
    'password' => [
        'letters' => ':Attribute moet minimaal één letter bevatten.',
        'numbers' => ':Attribute moet minimaal één cijfer bevatten.',
    ],
    'required' => 'Het veld :attribute is verplicht.',
    'string' => 'Het veld :attribute moet tekst zijn.',
    'unique' => 'Er bestaat al een account met dit :attribute.',

    'custom' => [],

    'attributes' => [
        'company_name' => 'bedrijfsnaam',
        'context' => 'accounttype',
        'email' => 'e-mailadres',
        'name' => 'naam',
        'password' => 'wachtwoord',
        'password_confirmation' => 'wachtwoordbevestiging',
        'remember' => 'ingelogd blijven',
        'token' => 'herstelcode',
    ],
];
