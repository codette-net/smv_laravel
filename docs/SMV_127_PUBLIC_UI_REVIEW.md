# SMV-127 — Public UI/UX Polish & Salary Filter Fix

Lokale oplevering, 19 december 2026. Branch: **fix/smv-127-public-ui-polish**.
Repository: /home/sojos/Projects/smv_laravel. De werkboom was schoon; main is
bijgewerkt van 315af43 naar actuele origin/main, c2f6db1, vóór het aanmaken van de
featurebranch. Geen worktree, clone, extra checkout of projectmap onder Documents.
Geen commit, push, featuremerge, serverwijziging of deployment uitgevoerd.

## 1. Oorzaken en bestaande implementatie

- **A:** homepage en /vacatures gebruiken al dezelfde VacancySearch en hetzelfde
  Blade-filterformulier. Bedragvelden waren type=number en de backend accepteerde
  uitsluitend cijfers met ctype_digit. Daardoor werd opmaak zoals € 3.100 afgewezen.
  Een expliciete overflowgrens ontbrak. De bestaande vergelijkbare
  maand-/uurloon-/ZZP-scopes waren correct en zijn behouden.
- Live zoeken vervangt alleen het resultaatfragment. Validatiefouten stonden buiten
  dat fragment en bleven achter. Focus werd bewaard bij de start van een request:
  een later antwoord kon die terughalen nadat iemand al in een ander veld werkte.
- **B:** de kaart koos al bedrijfscover vóór logo, met respectievelijk cover/contain.
  Het afbeeldingsvlak was lichtgrijs, de badge stond linksboven en een ontbrekende
  locatie werd weggelaten.
- **C:** de header gebruikte inline SVG's en aparte desktop-/mobiele accountmenu's.
  Pagina's regelen meestal zelf headerafstand. Blogdetail/-archief en het
  sollicitatieformulier misten die; het categorieoverzicht begon met breadcrumbs
  direct onder de header. Credits-teksten wisselden tussen credits, rechten en
  plaatsingsrechten.
- **D:** plaatsopties komen uit publieke vacatures en gebruiken de bestaande
  Alpine-dropdown met native GET-fallback. Er was geen eigen Laravel 404-view.
  Een vaste grijze randklasse kon de actieve blauwe dropdownrand overschrijven.

## 2. Implementatie en keuzes

### A — Salarisfilter

FilterAmount::parse() is de enige normalisatieregel, server-side gedeeld door beide
pagina's. Geen afwijkende JavaScript-parser. De zes gevraagde notaties worden integer
3100. Ook Unicode-spaties rond valuta/bedrag, voorloopnullen en meerdere correcte
duizendtalgroepen werken.

Punten en komma's groeperen hier uitsluitend duizendtallen van drie cijfers.
Decimalen, gemengde scheidingstekens, afkortingen, andere valuta, valutacodes en
periodetekst worden afgewezen. Geen afronding, conversie of gevolgtrekking over FTE.
De technische grens is 1..2147483647, passend bij de bestaande signed integerkolommen;
dit is geen inhoudelijk salarisplafond.

Geldige view-/filterstate bevat canonieke cijferstrings, de query gebruikt integers.
Tijdens live invoer blijft oorspronkelijke tekst/caret behouden, ook in de URL.
Een volledige paginalaad toont de genormaliseerde waarde. Ongeldige invoer blijft
herstelbaar; de volledige salaris-/tariefrange wordt dan niet toegepast, overige
filters blijven actief. De live response bevat actuele Nederlandse feedback en
werkt aria-invalid/aria-describedby bij. Interne markers voor queryarrays worden
niet als zichtbaar bedrag getoond.

Tekstvelden met numerieke invoermodus en placeholder 3100 behouden de bestaande
350 ms debounce, nu annuleerbaar bij verzenden, reset en browsergeschiedenis. Querynamen, inclusieve overlap, sortering, reset/geschiedenis en
maandloon/uurloon/ZZP blijven gescheiden. Focus/caret worden vlak vóór de
resultaatvervanging vastgelegd. Uitgeklapte filters scrollen met de pagina, zodat
ook een lang formulier zonder JavaScript volledig bereikbaar blijft; de dubbele
sticky-wrapper is verwijderd. De openingsfocus van dropdowns respecteert een
optie die inmiddels al focus heeft gekregen.

### B — Vacaturekaarten

- Wit afbeeldingsvlak, berekend #ffffff; bestaande 16:9-verhouding.
- Logo's standaard contain; echte bedrijfscoverafbeeldingen blijven cover.
- Optionele componentprop image-fit="contain|cover"; ontbrekende/ongeldige waarde
  valt terug op het bestaande afbeeldingsdoel. Geen database-/beheerinstelling.
- SMV-blauwe ribbon met het aangeleverde ster-SVG, plus dekkende badge linksonder
  met subtiele overlap naar de body. Extra ruimte voor het logo houdt ribbon,
  logo en bookmark gescheiden. Decoratie onderschept geen pointerevents.
- Bestaande afbeeldingloze fallback behouden. Lege/witruimtelocaties tonen Overal
  via presentatie; database en plaatsquery blijven ongewijzigd. De fallback wordt
  niet als extra plaatsoptie of fictieve fysieke vestiging toegevoegd.

Referentie: [Tabler Ribbon](https://docs.tabler.io/ui/components/ribbon).
Die specifieke URL was via de webtool niet bereikbaar; de officiële
Tabler-componentenindex bevestigde het ribbonpatroon. Geen Tabler-pakket geïnstalleerd.

### C — Navigatie, ruimte en Credits

De bestaande inline-SVG-aanpak is uitgebreid met kleine Lucide-iconen. Hoofdnavigatie,
accountmenu en mobiele varianten hebben gelijke maten/afstand. Beide accountmenu's
linken naar Mijn credits. SVG's komen uit de
[officiële Lucide-bron, versie 0.468.0](https://github.com/lucide-icons/lucide/tree/0.468.0/icons);
de bijbehorende ISC/MIT-licentie is meegeleverd. Geen runtime-afhankelijkheid of CDN.

De layout biedt een optionele main_spacing-sectie. Alleen blogdetail, blogarchief,
sollicitatieformulier en 404 kiezen extra headerafstand. Het categorieoverzicht
gebruikt de bovenruimte van de andere directoryheroes. Bestaande heroes,
accountpagina's en bedrijfsprofielen behouden hun eigen spacing.

Credits is doorgevoerd in accountoverzichten, bestel-/plaatsingsschermen,
betaal-/refundmails, terugmeldingen, validatieberichten en relevante Filament-labels.
Ook Beschikbare rechten en Bekijk rechten zijn aangepast. Technische identifiers,
routes (inclusief /account/plaatsingsrechten), statuswaarden, tabellen en commerciële
acties blijven behouden.

### D — Plaats zoeken en 404

De bestaande dropdown heeft een optionele searchable-modus, uitsluitend aangezet voor
plaats. Zoeken filtert bestaande labels, zonder nieuwe queryparameter of provider.
Pijltjes, Enter, Home/End en Escape werken binnen zichtbare opties. Escape herstelt
triggerfocus. Er is geen-resultatenfeedback en een native select zonder JavaScript.
Opties doorzoeken start geen vacaturequery; pas selectie doet dat. Actieve en
inactieve randklassen zijn exclusief.

De nieuwe errors/404.blade.php gebruikt de publieke SMV-shell, diagonale markering
met fade, Nederlandse uitleg en echte links naar homepage/vacatures.
Laravel blijft HTTP 404 leveren, ook bij ontbrekende/verborgen vacatures. De pagina
krijgt noindex, follow in productie en de bestaande niet-productiepolicy.

## 3. Bestanden per onderdeel

### A — Salarisfilter en live gedrag

- [app/Http/Controllers/HomeController.php](../app/Http/Controllers/HomeController.php)
- [app/Http/Controllers/VacancyController.php](../app/Http/Controllers/VacancyController.php)
- [app/Support/Vacancies/FilterAmount.php](../app/Support/Vacancies/FilterAmount.php)
- [app/Support/Vacancies/VacancySearch.php](../app/Support/Vacancies/VacancySearch.php)
- [resources/js/vacancy-live-search.js](../resources/js/vacancy-live-search.js)
- [resources/views/components/vacancy/filter-feedback.blade.php](../resources/views/components/vacancy/filter-feedback.blade.php)
- [resources/views/components/vacancy/filter-form.blade.php](../resources/views/components/vacancy/filter-form.blade.php)
- [resources/views/home.blade.php](../resources/views/home.blade.php)
- [resources/views/home/partials/vacancy-results.blade.php](../resources/views/home/partials/vacancy-results.blade.php)
- [resources/views/vacancies/index.blade.php](../resources/views/vacancies/index.blade.php)
- [resources/views/vacancies/partials/search-results.blade.php](../resources/views/vacancies/partials/search-results.blade.php)

### B — Gedeelde vacaturekaart

- [resources/views/components/vacancy/card.blade.php](../resources/views/components/vacancy/card.blade.php)

### C — Navigatie, spacing en Credits

- [app/Actions/ManualPlacements/ReleaseManualPlacementCredits.php](../app/Actions/ManualPlacements/ReleaseManualPlacementCredits.php)
- [app/Actions/Orders/CancelUnpaidOrder.php](../app/Actions/Orders/CancelUnpaidOrder.php)
- [app/Actions/Placements/AllocatePlacementCredit.php](../app/Actions/Placements/AllocatePlacementCredit.php)
- [app/Filament/Pages/VacancyRanking.php](../app/Filament/Pages/VacancyRanking.php)
- [app/Filament/Resources/Companies/Schemas/CompanyInfolist.php](../app/Filament/Resources/Companies/Schemas/CompanyInfolist.php)
- [app/Filament/Resources/ManualPlacements/ManualPlacementResource.php](../app/Filament/Resources/ManualPlacements/ManualPlacementResource.php)
- [app/Filament/Resources/Orders/OrderResource.php](../app/Filament/Resources/Orders/OrderResource.php)
- [app/Filament/Resources/Orders/Pages/ViewOrder.php](../app/Filament/Resources/Orders/Pages/ViewOrder.php)
- [app/Filament/Resources/Packages/PackageResource.php](../app/Filament/Resources/Packages/PackageResource.php)
- [app/Filament/Resources/Vacancies/Pages/EditVacancy.php](../app/Filament/Resources/Vacancies/Pages/EditVacancy.php)
- [app/Filament/Resources/Vacancies/Pages/ViewVacancy.php](../app/Filament/Resources/Vacancies/Pages/ViewVacancy.php)
- [app/Filament/Resources/Vacancies/Schemas/VacancyForm.php](../app/Filament/Resources/Vacancies/Schemas/VacancyForm.php)
- [app/Filament/Widgets/OperationalAttentionOverview.php](../app/Filament/Widgets/OperationalAttentionOverview.php)
- [app/Http/Controllers/AccountController.php](../app/Http/Controllers/AccountController.php)
- [app/Support/Commerce/PlacementCreditPresentation.php](../app/Support/Commerce/PlacementCreditPresentation.php)
- [app/Support/Vacancies/BulkPublicationEligibility.php](../app/Support/Vacancies/BulkPublicationEligibility.php)
- [app/Support/Vacancies/VacancyPublicationEligibility.php](../app/Support/Vacancies/VacancyPublicationEligibility.php)
- [resources/icons/LICENSE-lucide](../resources/icons/LICENSE-lucide)
- [resources/views/account/index.blade.php](../resources/views/account/index.blade.php)
- [resources/views/account/orders/show.blade.php](../resources/views/account/orders/show.blade.php)
- [resources/views/account/orders/success.blade.php](../resources/views/account/orders/success.blade.php)
- [resources/views/account/placements.blade.php](../resources/views/account/placements.blade.php)
- [resources/views/applications/create.blade.php](../resources/views/applications/create.blade.php)
- [resources/views/blog/archive.blade.php](../resources/views/blog/archive.blade.php)
- [resources/views/blog/show.blade.php](../resources/views/blog/show.blade.php)
- [resources/views/components/app/header.blade.php](../resources/views/components/app/header.blade.php)
- [resources/views/components/ui/icon.blade.php](../resources/views/components/ui/icon.blade.php)
- [resources/views/filament/pages/vacancy-ranking.blade.php](../resources/views/filament/pages/vacancy-ranking.blade.php)
- [resources/views/layouts/public.blade.php](../resources/views/layouts/public.blade.php)
- [resources/views/mail/commercial/payment-confirmation-text.blade.php](../resources/views/mail/commercial/payment-confirmation-text.blade.php)
- [resources/views/mail/commercial/payment-confirmation.blade.php](../resources/views/mail/commercial/payment-confirmation.blade.php)
- [resources/views/mail/commercial/refund-confirmation-text.blade.php](../resources/views/mail/commercial/refund-confirmation-text.blade.php)
- [resources/views/mail/commercial/refund-confirmation.blade.php](../resources/views/mail/commercial/refund-confirmation.blade.php)
- [resources/views/vacancies/categories/index.blade.php](../resources/views/vacancies/categories/index.blade.php)
- [resources/views/vacancy-placement/preview.blade.php](../resources/views/vacancy-placement/preview.blade.php)
- [resources/views/vacancy-placement/success.blade.php](../resources/views/vacancy-placement/success.blade.php)

### D — Zoekbare plaatskeuze en 404

- [resources/views/components/ui/select-dropdown.blade.php](../resources/views/components/ui/select-dropdown.blade.php)
- [resources/views/errors/404.blade.php](../resources/views/errors/404.blade.php)

### Tests

- [tests/Browser/accounts.spec.mjs](../tests/Browser/accounts.spec.mjs)
- [tests/Browser/public.spec.mjs](../tests/Browser/public.spec.mjs)
- [tests/Browser/smv-123-publication.spec.mjs](../tests/Browser/smv-123-publication.spec.mjs)
- [tests/Browser/smv-124-backoffice.spec.mjs](../tests/Browser/smv-124-backoffice.spec.mjs)
- [tests/Browser/smv-127-polish.spec.mjs](../tests/Browser/smv-127-polish.spec.mjs)
- [tests/Browser/staff.spec.mjs](../tests/Browser/staff.spec.mjs)
- [tests/Browser/support/browser.mjs](../tests/Browser/support/browser.mjs)
- [tests/Feature/AccessibilityRegressionTest.php](../tests/Feature/AccessibilityRegressionTest.php)
- [tests/Feature/BackofficeDashboardTest.php](../tests/Feature/BackofficeDashboardTest.php)
- [tests/Feature/CommerceAccountUxTest.php](../tests/Feature/CommerceAccountUxTest.php)
- [tests/Feature/CommercialLifecycleNotificationTest.php](../tests/Feature/CommercialLifecycleNotificationTest.php)
- [tests/Feature/ManualPlacementTest.php](../tests/Feature/ManualPlacementTest.php)
- [tests/Feature/OperationalAttentionOverviewTest.php](../tests/Feature/OperationalAttentionOverviewTest.php)
- [tests/Feature/PlacementEntitlementTest.php](../tests/Feature/PlacementEntitlementTest.php)
- [tests/Feature/PublicLayoutTest.php](../tests/Feature/PublicLayoutTest.php)
- [tests/Feature/PublicUiPolishTest.php](../tests/Feature/PublicUiPolishTest.php)
- [tests/Unit/FilterAmountTest.php](../tests/Unit/FilterAmountTest.php)

### Documentatie

- [docs/BACKLOG.md](../docs/BACKLOG.md)
- [docs/BROWSER_SMOKE.md](../docs/BROWSER_SMOKE.md)
- [docs/FRONTEND.md](../docs/FRONTEND.md)
- [docs/SMV_127_PUBLIC_UI_REVIEW.md](../docs/SMV_127_PUBLIC_UI_REVIEW.md)

## 4. Verificatie


### Laravel-tests

- Baseline: **52 geslaagd / 409 assertions** voor lijst/layout, toegankelijkheid en vergoeding.
- Volledige Laravel-suite: **1033 geslaagd / 6689 assertions**; PHP 8.3.6,
  in-memory SQLite, process-only geheugenlimiet 1 GB.
- Na de laatste tekst-/foutpresentatiecorrecties: **115 geslaagd / 1009 assertions**.

### Browserchecks

- Browser: **39 geslaagd**, 1 overgeslagen; Chromium, lokale testdatabase.

### Laravel Pint

- Laravel Pint: geslaagd, inclusief controle met --dirty --test.

### Vite-build

- Vite-productiebuild: geslaagd met bestaande dependencies.

### Syntax, Blade en routes

- PHP/Blade-compilatie, JavaScript-syntax, routelijst en diff: geslaagd.

Nieuwe regressies: alle notaties, Unicode/ongeldige bytes, foutieve groepering,
decimalen, nul/negatief, overflow, inclusieve grenzen, maand/uurloon/ZZP en oude
uur-alias, combinaties, full-page/live feedback, locatie zonder mutatie, kaart-fit,
decoratie, HTTP 404 en headerafstand. Browserchecks: 320/375/768/1024/1440 px,
toetsenbord, reset/geschiedenis, native GET zonder JavaScript en een doelbewust
vertraagde response met focuswissel.

Bestaande browserverwachtingen zijn gericht bijgewerkt voor huidige design tokens,
gescopeerde labels, het verplichte-veldteken/wachtwoordknopje, de bestaande
afbeeldingloze Company-fixture, huidige koppen, commerciële paginering en Credits.
Lege sollicitaties worden getest met zowel native browser- als servervalidatie.
Er zijn geen algemene runtimefouten genegeerd. Alleen de bewust JavaScript-uitgeschakelde
context verwacht CSP-geblokkeerde scriptrequests voor de lokale Vite-build; andere
laadfouten blijven fouten.

De volledige PHP-suite omvat checkout, betalingen/credits, accounts, Filament,
imports, canonicals, indexering, sitemap en redirects. Geen wijzigingen in .env,
dependency-lockfiles, database/migraties, routes of public/.htaccess.
Buildbestanden staan in het bestaande genegeerde public/build.

## 5. Resterende aandachtspunten

Lokale implementatie en de geselecteerde controles zijn afgerond. Handmatige review en Hostinger-deployment staan nog open. De wijzigingen zijn niet gecommit. Bevestig na deployment de echte assets, logo-inhoud en mobiele/screenreaderervaring.

Geen productie-, MySQL-, echte SMTP/Stripe/feed-, Safari- of fysieke mobiele controle.
Lokale browserfixtures gebruiken arraymail en de fake betaalgateway; de bestaande
guard blokkeert externe browserrequests. De optionele directe-contactcheck wordt
overgeslagen wanneer lokale contactlinks niet zijn geconfigureerd.

## 6. Hostinger — uitsluitend handmatig na review

De gebruiker bevestigde op 19 december 2026 de bestaande live Laravel-root:

**/home/u478168778/domains/salesenmarketingvacatures.nl/smv**

Gebruik die bestaande installatie. De historische voorgestelde map laravel-production
uit SMV-074 wordt hier niet gebruikt. Geen document-rootwijziging, nieuwe installatie,
migratie, seed of .env-wijziging nodig voor SMV-127. Deze instructies zijn niet uitgevoerd.

### 6.1 Lokale release

Review en commit/merge de branch zelf volgens het bestaande proces. Gebruik daarna
de goedgekeurde commit in de bestaande repository. De controles eisen die HEAD en een
schone werkboom; vul de volledige goedgekeurde SHA in:

    cd ~/Projects/smv_laravel
    SMV_RELEASE_SHA='VUL_HIER_DE_GOEDGEKEURDE_VOLLEDIGE_COMMIT_SHA_IN'
    test "$(git rev-parse HEAD)" = "$SMV_RELEASE_SHA"
    test -z "$(git status --porcelain)"
    npm ci
    npm run build
    git archive --format=tar.gz --output=/tmp/smv-127-application.tgz "$SMV_RELEASE_SHA"
    tar -czf /tmp/smv-127-assets.tgz -C public build
    cd /tmp
    sha256sum smv-127-application.tgz smv-127-assets.tgz > smv-127-SHA256SUMS

Upload deze drie bestanden via de bestaande hPanel/SFTP/SSH-methode naar de private
map /home/u478168778/smv-127-release/. Geen .env, lokale databases, node_modules,
testresultaten of lokale storage uploaden. Git archive bevat gereviewde bron;
public/build wordt apart meegeleverd.

### 6.2 Controle en herstelmogelijkheid op Hostinger

Maak eerst de gebruikelijke Hostinger-backup van database/media. Onderstaande
PHP-/Composerpaden komen uit het operationele runbook; controleer de runtime-uitvoer.
De release-/backupmappen staan buiten de publieke document-root.

    set -euo pipefail
    SMV_APP_ROOT=/home/u478168778/domains/salesenmarketingvacatures.nl/smv
    SMV_RELEASE_DIR=/home/u478168778/smv-127-release
    SMV_PHP=/usr/bin/php
    SMV_COMPOSER=/usr/local/bin/composer
    cd "$SMV_APP_ROOT"
    test -f artisan
    test -f public/index.php
    test -f .env
    "$SMV_PHP" -v
    "$SMV_PHP" "$SMV_COMPOSER" check-platform-reqs --lock --no-dev
    (cd "$SMV_RELEASE_DIR" && sha256sum -c smv-127-SHA256SUMS)
    cmp composer.lock <(tar -xOf "$SMV_RELEASE_DIR/smv-127-application.tgz" composer.lock)
    "$SMV_PHP" artisan migrate:status --no-interaction
    SMV_BACKUP_DIR="/home/u478168778/smv-backups/$(date -u +%Y%m%dT%H%M%SZ)"
    mkdir -p -m 700 "$SMV_BACKUP_DIR"
    tar -czf "$SMV_BACKUP_DIR/code-before-smv-127.tgz" \
        --exclude='./.git' --exclude='./.env' --exclude='./storage' \
        --exclude='./node_modules' --exclude='./vendor' \
        --exclude='./test-results' --exclude='./playwright-report' .
    printf '%s\n' "$SMV_BACKUP_DIR"

De lockfilevergelijking borgt deze update zonder dependencydelta. Verschilt die, of
zijn er andere niet-beoordeelde migraties in de gekozen release, beoordeel die delta
apart vóór verdergaan. SMV-127 zelf heeft geen migratie; voer daarvoor geen
migrate/seed uit.

### 6.3 Bron, assets en caches

Voer dit in hetzelfde shellvenster uit, zodat bovenstaande variabelen behouden blijven:

    "$SMV_PHP" artisan down --retry=60
    tar -xzf "$SMV_RELEASE_DIR/smv-127-application.tgz" -C "$SMV_APP_ROOT"
    tar -xzf "$SMV_RELEASE_DIR/smv-127-assets.tgz" -C "$SMV_APP_ROOT/public"
    "$SMV_PHP" "$SMV_COMPOSER" install --no-dev --no-interaction --prefer-dist --optimize-autoloader
    "$SMV_PHP" artisan config:cache
    "$SMV_PHP" artisan route:cache
    "$SMV_PHP" artisan view:cache
    "$SMV_PHP" artisan up

Composer gebruikt uitsluitend de gereviewde, identieke lockfile. Bestaande .env,
database, storage/media, symlinks, cron en betaalconfiguratie blijven behouden.
Verwijder bestaande gehashte buildassets niet tijdens de update: reeds geopende
browserpagina's kunnen de oudere bestandsnamen nog gebruiken.

### 6.4 Controle

    curl --silent --show-error --output /dev/null --write-out '%{http_code}\n' \
        https://www.salesenmarketingvacatures.nl/
    curl --silent --show-error --output /dev/null --write-out '%{http_code}\n' \
        https://www.salesenmarketingvacatures.nl/vacatures
    curl --silent --show-error --output /dev/null --write-out '%{http_code}\n' \
        https://www.salesenmarketingvacatures.nl/smv-127-niet-bestaand

Verwacht 200, 200, 404. Controleer desktop/mobiel: homepage/listing, alle zes
bedragnotaties, ongeldig bedrag, gecombineerde plaatskeuze, reset/terug,
logo-/fallback-/uitgelichte kaart, accountmenu/Credits, blogartikel, categorieoverzicht
en sollicitatieformulier. Controleer assets/console en de ongewijzigde canonical-,
robots- en redirectuitvoer. Gebruik gecontroleerde accounts voor account/Filament-smoke;
een echte betaling is niet nodig voor deze UI-controle.

### 6.5 Terugzetten

Zet Laravel kort in onderhoud en gebruik de codebackup uit 6.2 met behoud van live
database/media. Verplaats de nieuw toegevoegde resources/views/errors/404.blade.php
naar de private backupmap; Laravel selecteert die view automatisch. Herstel
code-before-smv-127.tgz in dezelfde app-root en herbouw autoload/config/route/view-caches
met dezelfde lockfile. Haal de app uit onderhoud en herhaal de status-/assetcontrole.
Overige nieuwe component-/helperbestanden zijn na herstel van oude aanroepende code
niet actief; quarantaineer ze volgens de gereviewde added-files-diff voor een exacte
bestandsrestore. Geen databaserollback nodig voor deze code-/assetwijziging.
