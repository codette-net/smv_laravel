<?php

use App\Imports\Mapping\CompensationTextParser;

test('compensation amounts retain whole major units across supported representations', function (mixed $input, string $format, int $expected) {
    expect((new CompensationTextParser)->amount($input, $format))->toBe($expected);
})->with([
    [4000, 'auto', 4000], [4000.0, 'auto', 4000], ['4000', 'auto', 4000],
    ['4,000', 'decimal_dot', 4000], ['4.000', 'decimal_comma', 4000],
    ['4000.00', 'auto', 4000], ['4000,00', 'auto', 4000],
    ['4.000,00', 'auto', 4000], ['4,000.00', 'auto', 4000],
    ['4.000.000', 'auto', 4000000], ['4,000,000', 'auto', 4000000],
    ['4.000', 'decimal_dot', 4], ['4,000', 'decimal_comma', 4],
    ['0004000.00', 'decimal_dot', 4000], ['0.00', 'auto', 0],
    ['2147483647', 'auto', 2147483647],
]);

test('compensation rejects ambiguous fractional malformed and overflowing amounts', function (mixed $input, string $format = 'auto') {
    expect((new CompensationTextParser)->amount($input, $format))->toBeNull();
})->with([
    ['4,000'], ['4.000'], ['4.500'], ['4000.000'],
    ['4000.50'], ['4000,50'], ['4,000.50'], ['4.000,50'], [4000.5],
    ['4.00.00'], ['4,00,000'], ['4 000'], ['4e3'], ['4k'], ['-4000'],
    ['2147483648'], ['9999999999999999999999999999'], [true], [[]],
    ['4.000,00', 'decimal_dot'], ['4,000.00', 'decimal_comma'], ['4000', 'unverified'],
]);

test('compensation text keeps complete ranges and explicit metadata', function (string $input, string $format, int $min, ?int $max, string $currency, string $period) {
    expect((new CompensationTextParser)->parse($input, $format))->toBe([
        'min' => $min, 'max' => $max, 'currency' => $currency, 'period' => $period, 'warnings' => [], 'errors' => [],
    ]);
})->with([
    ['€ 4.000 - € 8.500 per maand', 'decimal_comma', 4000, 8500, 'EUR', 'month'],
    ['€3200 - €3800 Month', 'auto', 3200, 3800, 'EUR', 'month'],
    ['€40000.00 - €85000.00 per year', 'auto', 40000, 85000, 'EUR', 'year'],
    ['€4000.00 - €4750.00 per month', 'decimal_dot', 4000, 4750, 'EUR', 'month'],
    ['€100000.00 - €300000.00 per year', 'auto', 100000, 300000, 'EUR', 'year'],
    ['$125.00 - $150.00 per hour', 'auto', 125, 150, 'USD', 'hour'],
    ['GBP 4000,00 per week', 'auto', 4000, null, 'GBP', 'week'],
]);

test('invalid text never shifts a surviving endpoint or loses a negative sign', function (string $input) {
    $result = (new CompensationTextParser)->parse($input);
    expect($result['min'])->toBeNull()->and($result['max'])->toBeNull()->and($result['errors'])->not->toBeEmpty();
})->with([
    '€4.000 - €8500 per month', '€4000.50 - €8500 per month',
    '€-4000 - €8500 per month', '-€4000 per month', '€4000 - -€8500 per month',
    '€4 000 per month', '€4k - €8k per month', '€4000 / €8500 per month',
    '€3000 - €4000 per month for 40 hours', 'in overleg',
]);

test('conflicting or absent period and currency generate diagnostics without inventing metadata', function () {
    $parser = new CompensationTextParser;
    $conflicting = $parser->parse('€4000 - $8500 per month or year');
    $absent = $parser->parse('4000.00');
    expect($conflicting['currency'])->toBeNull()->and($conflicting['period'])->toBeNull()
        ->and($conflicting['warnings'])->toHaveCount(2)
        ->and($absent['min'])->toBe(4000)->and($absent['currency'])->toBeNull()
        ->and($absent['period'])->toBeNull()->and($absent['warnings'])->toHaveCount(2);
});
