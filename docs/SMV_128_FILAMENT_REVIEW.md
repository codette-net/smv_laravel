# SMV-128 — Filament polish en publicatieregressie

## Audit en oorzaak

Werk in de bestaande repository op `feature/smv-128-filament-polish`. Schone start op
`24a50ee`, inclusief merge van SMV-127 (`9d14468`). Na fetch liep lokale main twee
commits voor op origin/main; geen remote commits ontbraken. Geen worktree of clone.

Overlap: SMV-073A beheert individuele legacygoedkeuring, SMV-116 creditactivatie,
SMV-123/G/F/H handmatige bestellingen en mail, SMV-124 bulkpublicatie en het scoped
Filament-thema, SMV-127E vergoedingsmetadata. Die implementaties zijn uitgebreid.

Het reproduceerbare defect zit in `VacancyForm`: voor editors werd de optie
Gepubliceerd ook bij een reeds gepubliceerde vacature verwijderd wanneer
`canEditorPublish` niet opnieuw slaagde. Dat treft met name goedgekeurde
legacyvacatures, gemodereerde werkgeversvacatures zonder credits en feedvacatures
waarvan de bron niet voor automatische publicatie is goedgekeurd. De actuele
formulierwaarde ontbrak dan in de toegestane opties. Na individuele goedkeuring kon
het formulier dus zijn eigen opgeslagen status niet meer accepteren.

`EditVacancy` onderscheidde reeds bestaande publicatie van een nieuwe overgang;
model-events resetten de status niet. `ActivatePlacementCredit` activeert hetzelfde
credit idempotent en verlengt de oorspronkelijke termijn niet. Chromium reproduceerde daarnaast de statusverschuiving: na publiceren uit Pending
verdween een optie uit de native select, waarna DOM-morphing de zichtbare keuze naar
Verlopen verschoof, terwijl de database nog Gepubliceerd bevatte. Een volgende save
kan die verkeerde keuze opslaan. Een dynamische `wire:key` op het native statusveld
ververst het veld wanneer opgeslagen status of toegestane opties wijzigen.
Er is geen toegang tot de specifieke feedbackdatabase gebruikt.
Er zijn geen credits gerepareerd of gefabriceerd.

De huidige opgeslagen status blijft nu altijd een geldige optie en de native select
wordt veilig opnieuw opgebouwd wanneer de opties wijzigen. Nieuwe overgangen
blijven alle bestaande controles doorlopen. Een aanvullend defect: de eligibilityquery
sloot verlopen credits niet uit. Ze sluit die nu uit, naast reeds bestaande controle
op reversal, review, bedrijf, pakket en vervulling. Actieve records mogen inhoudelijk
worden bewerkt zonder verlopen rechten te herstellen; lifecycle en einddatums blijven
leidend. Creditdetails worden niet meer verborgen achter moderatiecopy wanneer een
record zonder pakket toch een creditrelatie heeft.

## Gewijzigde bestanden en presentatie

- `app/Filament/Resources/Vacancies/Schemas/VacancyForm.php`: statusopties en uitleg,
  volledige breedte beschrijving, eigen salaris- en inklapbare ZZP-sectie. Beide
  veldgroepen blijven aanwezig en dehydrateren onafhankelijk; geen wisselknop wist
  gegevens. Bestaande defaults, velden en validatie blijven behouden. SEO-uitleg
  verwijst naar de bestaande automatisch afgeleide metadata; geen nieuw SEO-model.
  Importprovenance staat ingeklapt.
- `app/Support/Vacancies/VacancyPublicationEligibility.php`: uitleg en vervalcontrole.
- `app/Filament/Resources/Vacancies/Tables/VacanciesTable.php`: kopieerbaar `V-{id}`,
  Bron, zichtbare sorteerbare Aangemaakt op, compacte koppen en wrapping. Huidige staat
  heet nu **Beschikbaarheid** en is optioneel: status plus planning, vervulling,
  deadline en verval heeft operationele betekenis. Status blijft zichtbaar. Publicatie
  is optioneel; overige datums blijven beschikbaar via kolomkeuze. Uitgelicht vervangt
  de lange kolom- en filtertitel. Geen commerciële velden verwijderd.
- `app/Filament/Resources/Companies/Tables/CompaniesTable.php`: kopieerbaar `B-{id}`,
  zichtbare Aangemaakt op, compacte datums en namen, eigenaar blijft opvraagbaar.
  Commerciële prioriteit heet Prioriteit en is optioneel, met dezelfde editregels.
  Beide tabellen behouden de beoordelingswachtrij vooraan, daarna nieuwste aanmaakdatum
  en ID. Expliciete kolomsortering blijft leidend.
- `app/Filament/Resources/ManualPlacements/ManualPlacementResource.php` en
  `Pages/ViewManualPlacement.php`: Overzicht → Bestelde producten → Operationele acties
  → Credits → Historie en techniek. Rustige badges, bestaande financiële acties,
  ingeklapte annulering en historie, bestaande notificatiestatussen alleen voor admins.
  Injectie van acties gebruikt een benoemde sectiesleutel in plaats van arrayposities.
  Geen verandering aan acties, betaling, idempotentie, audit of mailverzending.
- `resources/css/filament/dashboard/theme.css`: alleen Filament-datarijen krijgen
  subtiele zebraweergave; hover en selectie behouden hun native styling. Beschrijving
  minimaal 24rem hoog; compacte datumcellen en afbreekbare historische referenties.
- `tests/Feature/FilamentVacancyLifecycleRegressionTest.php`: rollen × bron, herhaald
  bewaren, oorspronkelijke termijn en één activatie, ongeldige credits, gesloten
  lifecycle, salaris/tariefbehoud, identificatie en SQL-sortering.
- `tests/Browser/smv-128-filament.spec.mjs`: echte formulier-save, tabellen mobiel en
  dark mode, volgorde en inklappen van ordersecties. Bestaande SMV-123 browsertest
  opent nu eerst de ingeklapte annulering.

## Verificatie

Nulmeting: 94 gerichte Pest-tests / 695 assertions groen. Build en scoped Pint geslaagd.
Na de definitieve statusveldwijziging: 87 gerichte tests / 628 assertions groen,
inclusief de 28 nieuwe regressiegevallen. Een eerdere volledige ronde: 1.077 tests /
7.293 assertions groen. De laatste volledige ronde inclusief het extra geval:
1.077 geslaagd, één ongerelateerde bestaande Faker-assertion mislukt (7.304 assertions).
`CandidateApplicationHistoryTest` koos toevallig vacaturetitel `Hoofd`; de test zocht
die tekst in de volledige HTML en vond hem in de navigatie. Afzonderlijke hertest van
dat ongewijzigde bestand: 25 tests / 88 assertions groen. Geen kandidaatcode gewijzigd.

De browser vond de echte native-select-verschuiving en bevestigde daarna behoud van
Gepubliceerd bij publiceren en twee saves. Bestaande voorbereide SMV-123 selectoren
zijn bijgewerkt voor verplichte labels, afgekorte referenties, expliciete tabelzoeker,
Filament-tooltips en huidige fixture-bronlink. Een overlappende validatieronde raakte
een tijdelijk verwijderd Vite-manifest uit een bestaande assettest; de browser is
daarna afzonderlijk uitgevoerd. Alle 11 geselecteerde browsergevallen zijn op de definitieve code geslaagd:
10 in de gezamenlijke ronde (49,9 s), de gecorrigeerde bestaande creditdetailcheck
in een afzonderlijke hertest (8,5 s). De drie SMV-128 checks omvatten daadwerkelijk
publiceren, tweemaal opslaan en herladen, editorhoogte/breedte, mobiele tabellen in
licht/donker en de operationele ordersecties met ingeklapte historie.
Lokale logs: `/tmp/smv128-browser-complete.log`,
`/tmp/smv128-browser-credit-final.log`, `/tmp/smv128-final-focused.log`,
`/tmp/smv128-suite-final.log`, `/tmp/smv128-candidate-recheck.log`.

Scoped Pint, `git diff --check`, `route:list` en `npm run build` slagen. Tests gebruiken
PHP 8.3 en geïsoleerde SQLite; geen MySQL/Hostinger-acceptatie geclaimd.
Geen schema- of dependencywijziging. Geen productie- of stagingdata gelezen of gewijzigd.

## Handmatige Hostinger-procedure — niet uitgevoerd

Na review handmatig commit/push/PR/merge afhandelen. Deploy uitsluitend de goedgekeurde
release op main. Onderstaande stappen zijn een applicatie-update voor de bestaande
installatie, geen eerste installatie of datamigratie. Gebruik de eerder geverifieerde
Hostinger SSH-alias, Laravel-root en PHP 8.3 CLI; vul geen gegokte paden in. Bewaar eerst
bestanden en database volgens de bestaande SMV-074 backup/restoreprocedure.

Lokaal, na de handmatige Git-review en merge:

```bash
git switch main
git pull --ff-only
git status --short
composer install --no-interaction --prefer-dist
npm ci
npm run build
php8.3 artisan test --compact
```

Ga alleen verder bij een schone werkboom en geslaagde checks. Stel lokaal
`SMV_DEPLOY_HOST` in op de geverifieerde SSH-alias en `SMV_DEPLOY_ROOT` op de bestaande
absolute Laravel-root. Controleer eerst de kopieerselectie:

```bash
rsync -azn --itemize-changes \
  --exclude='.git/' --exclude='.env' --exclude='.env.*' \
  --exclude='storage/' --exclude='bootstrap/cache/' \
  --exclude='node_modules/' --exclude='vendor/' --exclude='public/hot' \
  --exclude='public/storage' --exclude='tests/' --exclude='test-results/' \
  --exclude='playwright-report/' --exclude='database/*.sqlite*' \
  ./ "${SMV_DEPLOY_HOST}:${SMV_DEPLOY_ROOT}/"
```

Zet de bestaande site tijdens de feitelijke bestandsoverdracht kort in onderhoud met
`php artisan down`, uitgevoerd vanuit de geverifieerde Laravel-root met de juiste PHP
CLI. Voer exact dezelfde rsync uit zonder `n` in `-azn`. Gebruik geen `--delete`.
De bestaande `.env`, uploads en runtimegegevens blijven op de host. Controleer dat geen
oude `public/hot` aanwezig is en dat webroot nog naar `public/` wijst.

Op de host vanuit die root, met dezelfde PHP CLI en Composer die PHP 8.3 gebruikt:

```bash
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
php artisan optimize:clear
php artisan optimize
php artisan queue:restart
php artisan up
```

SMV-128 heeft geen migraties: geen fresh/seed/schemareset uitvoeren. Controleer daarna
login, vacature opslaan, credittermijn, handmatige bestelling, CSS in licht/donker,
HTTP-statussen en logs. Bij problemen de vooraf bewaarde applicatieversie inclusief
bijbehorende build terugplaatsen en caches vernieuwen. Nooit kandidaatdata of uploads
overschrijven met lokale fixtures. De algemene SMV-074 releasevoorwaarden blijven gelden.
