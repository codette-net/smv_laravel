# SMV-127E — Public UI/UX feedbackronde 2

Lokale implementatie en review, 19 december 2026. Zie ook
[SMV-127A–D](SMV_127_PUBLIC_UI_REVIEW.md) voor de eerdere, behouden wijzigingen.

## 1. Branch en werkboom

Repository: /home/sojos/Projects/smv_laravel. De gevraagde branch
feature/smv-127-public-polish bestaat niet. Na controle van status, diff en geschiedenis is
doorgewerkt op de bestaande fix/smv-127-public-ui-polish, HEAD c2f6db1. De niet-gecommitte
SMV-127A–D-wijzigingen zijn behouden; de tracked begin-diff is lokaal bewaard voor vergelijking.
Geen worktree, clone, andere projectmap, commit, merge, push of deployment gemaakt.
De hieronder genoemde bestanden zijn de E-delta; de grotere Git-diff bevat ook A–D.

## 2. Oorzaak en salarissemantiek

De alleen-lezen lokale diagnose van ‘jos viert feest’ bij Schoenen Expert SE, record 76,
toont salary_min=44, salary_max=55, salary_period=hour,
salary_basis=gross_offered_hours, maar salary_currency=NULL. Alle rate-velden zijn leeg.
De publieke tekst kan het bedrag en de periode tonen; de zoekquery vereist expliciete EUR.
De EUR-placeholder in Filament was geen opgeslagen standaardwaarde. Ontbrekende valuta
verklaart de uitsluiting; er is geen FTE-vereiste voor uurloon en geen uur/maand-conversie.
Dit is lokale data-evidence, geen claim over de huidige productiedatabase.

Het bestaande betrouwbare vergelijkingscontract blijft leidend:

- Maandloon: salary_* met EUR, month en bevestigde bruto FTE-basis.
- Bruto uurloon: salary_* met EUR en hour; geen maandloon/FTE-omrekening.
- ZZP: rate_* met EUR en hour; nooit salary_* als vervangend tarief.
- Inclusieve overlap: vacaturemaximum >= zoekminimum en vacatureminimum <= zoekmaximum.
  Een ontbrekend vacature-eindpunt gebruikt het andere beschikbare eindpunt. 44–55 matcht
  dus 44–100 en exact 55; 56–100 matcht niet. Lege zoekgrenzen begrenzen die kant niet.
- Positieve gehele bedragen blijven canoniek; onbetrouwbare valuta/periode/basis wordt
  niet uit presentatie, functie, bedragen of arbeidsduur afgeleid.

Filament toont de zoekbaarheidsreden en vraagt valuta/periode bij nieuwe of gewijzigde
bedragen. Een ongewijzigde onzekere legacyvergoeding blokkeert geen losse titelwijziging.
De regressiefixture met exact dezelfde 44–55/uur/ontbrekende valuta wordt pas gevonden nadat
EUR expliciet via Filament is opgeslagen; gross_offered_hours blijft daarbij behouden.

**Open data-actie:** laat de bevoegde beheerder de werkelijke valuta van record 76 bevestigen
en alleen dan EUR opslaan in Filament. Deze vacature is niet automatisch aangepast.
Bij imports moeten de bestaande mappingvelden vacancy.salary_currency, salary_period en,
voor maandloon, salary_basis expliciet uit een bevestigde bron komen. ZZP gebruikt rate_*.
Zie de bestaande compensatiemapping in IMPORTS.md; importerlogica is niet gewijzigd.

### Hybride bediening

De gebruiker heeft ‘meeschuiven en uitbreiden’ bevestigd. Twee native sliders staan naast
twee exact bewerkbare velden. Bij kruisende ingevulde bedragen schuift de andere grens mee.
De beginbereiken zijn 0–10.000 per maand en 0–250 per uur, met stap 100 respectievelijk 5.
Grotere geldige exacte invoer vergroot het sliderbereik tot de bestaande integerlimiet
2.147.483.647; bedragen worden niet op die sliderstap afgerond. Een pijltoets voegt de stap
toe aan het exacte huidige bedrag. Een leeg minimum/maximum blijft een onbegrensde GET-kant;
de slider-eindpositie vult dus niet stilzwijgend een maximum in.

FilterAmount levert dezelfde grammatica en limiet aan PHP en Alpine. 3100, 3.100, 3,100
en € 3.100 blijven 3100; decimalen/andere valuta worden niet gegokt. Ongeldige invoer blijft
de bestaande live-foutmelding geven. Wisselen van vergoedingstype wist bedragen om
omrekening tussen eenheden te vermijden. Querynamen, 350 ms debounce, reset en geschiedenis
gebruiken de bestaande vacaturezoekarchitectuur op beide pagina’s.

## 3. Gewijzigde bestanden per onderdeel

Paden hieronder zijn relatief aan de bestaande repository.

| Onderdeel | Bestanden |
| --- | --- |
| Salarisdiagnose/Filament | app/Filament/Resources/Vacancies/Schemas/VacancyForm.php; app/Support/Vacancies/VacancyCompensationInput.php |
| Gedeelde bedragen/sliders | app/Support/Vacancies/FilterAmount.php; resources/js/compensation-range.js; resources/views/components/vacancy/filter-form.blade.php; resources/css/app.css; resources/js/bootstrap.js |
| Blog en gerelateerde logo’s | resources/views/components/blog/card.blade.php; resources/views/components/company/vacancy-card.blade.php |
| Delen | resources/js/vacancy-share.js; resources/views/components/vacancy/share-button.blade.php; resources/views/components/ui/icon.blade.php; resources/js/bootstrap.js |
| Accountprofiel | app/Http/Controllers/AccountProfileController.php; app/Http/Requests/UpdateAccountProfileRequest.php; app/Http/Requests/UpdateAccountPasswordRequest.php; app/Providers/AppServiceProvider.php; routes/web.php; resources/views/account/profile.blade.php; resources/views/account/index.blade.php; resources/views/components/app/header.blade.php; resources/views/components/ui/input.blade.php |
| Adverteren/contact/wave | resources/views/blog/index.blade.php; resources/views/pages/advertising.blade.php; resources/views/pages/contact.blade.php; resources/views/components/ui/direct-contact.blade.php; resources/views/components/ui/section-wave.blade.php |
| Tests/fixtures | tests/Feature/AccountProfileSettingsTest.php; tests/Feature/PublicPolishFeedbackTest.php; tests/Browser/smv-127e-feedback.spec.mjs; tests/Browser/smv-118b.spec.mjs; tests/Browser/support/prepare-smv127e.php; tests/Browser/support/prepare-database.php |
| Documentatie | docs/FRONTEND.md; docs/ARCHITECTURE.md; docs/BROWSER_SMOKE.md; docs/BACKLOG.md; docs/SMV_127E_PUBLIC_UI_REVIEW.md |

Het ontbrekende gerelateerde logo kwam door een lege componentparameter zonder standaard
publicLogoUrl-resolutie; de publieke gerelateerde-query laadde company.media al mee.
De component gebruikt nu zelf dezelfde resolver, met grotere witte contain-weergave en
minder linkspadding. Overige contentvolgorde blijft behouden, met de gevraagde deelactie
onder de bestaande bewaaractie rechts. Ontbrekende logo’s houden hun bestaande fallback.

Delen gebruikt de vacature-URL met één utm_source=smv, utm_medium=internal_share en
utm_campaign=vacancy_share. Native share gaat voor clipboard; geweigerde clipboardtoegang
biedt een selecteerbare link. Annuleren van native share kopieert niet ongevraagd.
Er gaan geen accountgegevens mee. Canonicals, hoofdlinks en outbound sollicitatietracking
zijn behouden. De bestaande tooltip/focus- en globale reduced-motion-aanpak worden hergebruikt.

Blogafbeeldingen zijn afzonderlijke links; Lees artikel is outlined. Calendly/WhatsApp komen
uitsluitend uit PublicContactLinks, met bestaande HTTPS/hostvalidatie, zonder embed of
nieuwe configuratiewaarden. De contactpagina verwijdert het dubbele vierkante logo en houdt
het lange logo in de header. Het bestaande formulier, context, ontvangers en honeypot zijn
behouden. Adverteren en de blogindex gebruiken de kleine herbruikbare SVG-wave, met een transparante
onderzijde zodat de pagina-achtergrond doorloopt; andere schuine secties worden niet automatisch vervangen. Geen nieuwe dependency of databasekolom.

## 4. Accountbeveiliging

GET/PATCH /account/profiel en PUT /account/profiel/wachtwoord vallen binnen bestaande
auth/account-routing. Er is geen routeparameter waarmee een andere gebruiker gekozen kan
worden. Form Requests en expliciete veldenlijsten laten alleen eigen naam, e-mail of
wachtwoord toe. Rollen, permissies, gebruikers-ID, verificatiestatus en bedrijfsgegevens
zijn niet schrijfbaar via de aangeleverde payload. Beide schrijfroutes delen 6 aanvragen
per minuut per gebruiker/IP; bestaande CSRF- en sessiearchitectuur blijft van toepassing.

E-mailwijziging vereist het huidige wachtwoord, normaliseert de e-mail volgens de bestaande
authconventie, controleert uniciteit en vangt de database-uniciteitsrace af. Ze wist
email_verified_at en verstuurt de bestaande verificatiemail. Oude verificatiehashes passen
niet meer. Reset-tokens voor oud en nieuw adres worden gewist, remember-authenticatie roteert
en de huidige sessie-ID regenereert. Een mailfout maakt het nieuwe adres niet bevestigd;
de gebruiker krijgt bestaande herzendinstructies. Logs bevatten alleen user-ID/exceptiontype.

Wachtwoordwijziging vereist huidig wachtwoord, bevestiging en dezelfde sterkte als de
bestaande registratie/reset. De bestaande hashed cast, password broker en web guard blijven
leidend. Reset-/remember-tokens vervallen en de huidige sessie regenereert; Filament’s
password_hash_web wordt bijgewerkt zodat de initiërende sessie bruikbaar blijft.

De bestaande niet-blokkerende verificatie tijdens legacy-uitrol en Spatie-rolautorisatie
blijven behouden. Een nieuw onbevestigd adres geeft geen rol of nieuwe toegang. Gewone
andere websessies houden het bestaande sessielevensduurbeleid; er is geen nieuwe globale
uitlogfunctie toegevoegd. Bedrijfsprofielen en hun contactadressen veranderen niet mee.
Profielinstellingen zijn noindex/nofollow en ontbreken in de sitemap.

## 5. Verificatie

### Gerichte PHP-tests

- Bestaande baseline vóór E: 49 geslaagd / 721 assertions.
- Salaris, Filament, profiel, contact en bedragparser na implementatie: 86 geslaagd /
  503 assertions.
- Laatste gerichte controle na template-review: 33 geslaagd / 324 assertions.

### Volledige PHP-regressies

1050 geslaagd / 6993 assertions, PHP 8.3, in-memory SQLite, process-only geheugenlimiet
1 GB. Dit omvat bestaande checkout, betalingen/credits, accounts, Filament, imports,
canonicals, robots/indexering, redirects, sitemap en vacaturepublicatie.

    php8.3 -d memory_limit=1G vendor/bin/pest --compact

### Browserregressies

49 geslaagd, geen overgeslagen tests, Chromium met de bestaande geïsoleerde lokale
testdatabase en externe-requestguard. Geselecteerde suites: public, accounts, smv-118b,
smv-127-polish en smv-127e-feedback. De laatste run gebruikte uitsluitend tijdelijke
process-configuratie met testbestemmingen voor WhatsApp, Calendly en LinkedIn. Daardoor
is ook de anders optionele directe-contactcheck uitgevoerd; .env is niet aangepast.

Getest: maandloonstap 100 op 375 px, € 12.001 exact met bereikuitbreiding; uurloonstap 5,
exacte 44, kruisende grenzen, ZZP-scheiding, historie/reset/debounce en combinaties op beide
routes; alle eerdere bedragnotaties/ongeldige GET en locatiezoekfunctie. Verder bloglinks,
logo/fallback, gerelateerde kaarten op vacature-/bedrijf-/blogdetail, native share-stub,
geannuleerd delen, echte lokale clipboardfunctie, geweigerde clipboardtoegang met
geselecteerde handmatige link, focus/tooltip en reduced motion. Naam/e-mail/verificatie/
wachtwoord/opnieuw inloggen lopen via de echte publieke formulieren.

Contact/adverteren zijn visueel bekeken op 375 en 1440 px, inclusief de tijdelijke
contact-CTA’s en wave. Bestaande regressies controleren ook 320/768/1024 px en mobiele
navigatie. Lokale beelden (genegeerde testartefacten, geen releasebestanden):

- [Mobiele salarisbediening](../test-results/smv-127e-sliders-vacatures-375.png)
- [Gerelateerde kaart](../test-results/smv-127e-related-375.png)
- [Contact mobiel](../test-results/smv-127e-contact-375.png)
- [Contact desktop](../test-results/smv-127e-contact-1440.png)
- [Adverteren mobiel](../test-results/smv-127e-adverteren-375.png)
- [Adverteren desktop](../test-results/smv-127e-adverteren-1440.png)

### Laravel Pint

Geslaagd: php8.3 vendor/bin/pint --dirty --test.

### Vite-build

Geslaagd: npm run build, 64 modules met de bestaande dependencies. De finale build staat
in het bestaande genegeerde public/build, met manifest en gekoppelde CSS/JS-assets.

### Syntax, Blade, routes en diff

PHP-syntax: 41 gewijzigde/nieuwe PHP-bestanden geslaagd; JavaScript-syntax: 13 bestanden
geslaagd. view:cache en route:cache geslaagd. De routecachecontrole gebruikte een apart
/tmp-bestand; geen productiecache/configuratie gewijzigd. Route-inventaris: 125 app-routes,
waaronder de drie nieuwe geauthenticeerde profielroutes met throttling op beide schrijfroutes.
git diff --check geslaagd. De E-delta is vergeleken met de bewaarde A–D-begindiff;
alle tracked E-aanpassingen vallen binnen bovenstaande onderdelen.

De oude SMV-118B-browserstatuscontrole is beperkt tot de detail-deelactie, omdat gerelateerde
deelknoppen nu ook eigen toegankelijke statusmeldingen hebben. Er zijn geen runtimefouten
genegeerd om de tests te laten slagen.

## 6. Resterende aandachtspunten

De ontbrekende valuta van de genoemde echte lokale vacature vereist expliciete inhoudelijke
bevestiging door de beheerder. Er is geen bron- of productiedata automatisch gecorrigeerd.
De zoekbaarheidsuitleg in Filament beschrijft de opgeslagen toestand; na opslaan/herladen
toont zij de nieuwe toestand.

Geen echte SMTP, betaling, externe feed, productie-MySQL, Safari, fysieke telefoon of
screenreader getest. Native share is in Chromium gecontroleerd met een stub; de werkelijke
OS-share-sheet moet na deployment op een telefoon worden nagekeken. De laatste browserrun
controleert directe contactlinks met tijdelijke testconfiguratie; de PHP-tests controleren
geldige én ongeldige configuratie. Bevestig echte Calendly/WhatsApp-links en e-mailbezorging op de
bestaande productieconfiguratie. Er zijn geen .env-, lockfile-, migratie- of schemawijzigingen.

## 7. Hostinger — handmatig na review

De bevestigde actieve Laravel-root is:

    /home/u478168778/domains/salesenmarketingvacatures.nl/smv

De complete upload-, backup-, runtime-, cache- en herstelprocedure staat in
[SMV-127A–D, hoofdstuk 6](SMV_127_PUBLIC_UI_REVIEW.md#6-hostinger--uitsluitend-handmatig-na-review).
Gebruik die procedure voor één gereviewde release met A–E; niet alleen de E-bestanden.
Dezelfde smv-127-application.tgz en smv-127-assets.tgz bevatten na een handmatige commit
alle gereviewde bronbestanden en de nieuwste Vite-build. De huidige onzuivere werkboom kan
niet via git archive worden opgeleverd; review en commit/merge zijn handelingen van de
beheerder. Er is hier niets gecommit of gedeployd.

Concreet: lokaal na review de goedgekeurde SHA controleren, schone werkboom eisen, npm ci
en npm run build uitvoeren, bron met git archive en public/build apart inpakken, checksums
maken en uploaden naar /home/u478168778/smv-127-release. Op Hostinger artisan/.env en
PHP-platformvereisten controleren, checksum en identieke composer.lock vergelijken, hPanel
database/media-backup plus private codebackup maken. In onderhoud de twee archieven in
bovenstaande bestaande root uitpakken; composer install met de bestaande lockfile uitvoeren;
config:cache, route:cache en view:cache draaien; artisan up uitvoeren. De exacte commando’s
en runtimepaden staan in het gekoppelde hoofdstuk. Geen migrate, seed, nieuwe .env-waarde,
document-rootwijziging of queue-workerwijziging nodig voor deze release.

Aanvullende E-smoke na de bestaande 200/200/404-check:

1. Homepage en /vacatures: betrouwbare EUR/uurvacature met 44–55 zoeken via 44–100; exact
   55 laten matchen; 56–100 laten uitsluiten. Controleer maandloon en ZZP afzonderlijk,
   gekoppelde sliders, 3.100/€ 3.100, reset en browser Terug op mobiel en desktop.
2. Controleer de werkelijke valuta van de gemelde vacature in Filament. Sla EUR uitsluitend
   na inhoudelijke bevestiging op; controleer daarna beide publieke zoekpagina’s.
3. Blogafbeelding en Lees artikel openen dezelfde blog; gerelateerde logo’s laden en passen;
   share deelt de vacature met precies één waarde per UTM-key. Test echte telefoon en
   clipboard, tooltip/focus en de behouden sollicitatie-/canonical-URL’s.
4. Gebruik een gecontroleerd eigen testaccount voor /account/profiel: naam, huidige-password
   validatie, bevestigde nieuwe e-mail/bezorging/verificatielink, wachtwoord en opnieuw
   inloggen. Controleer behouden rollen en geen wijziging aan bedrijfscontactgegevens.
5. Contact/adverteren: echte geconfigureerde CTA’s, mobiel formulier/context/validatie,
   lange headerlogo en wave zonder overflow; controleer console, assets en bestaande SEO.

Terugzetten gebruikt dezelfde private codebackup en identieke lockfile/caches. Naast de
bestaande A–D-opmerking over de automatisch gekozen 404-view vallen E’s nieuwe routes weg
met herstel van routes/web.php. Quarantaineer de nieuwe E-bestanden uit de gereviewde
added-files-diff voor een exacte bestandsrestore. Er is geen databaseschema terug te draaien;
reeds door gebruikers bevestigde profielwijzigingen blijven geldige data.


## 8. Aanvullende visuele feedback — 19 december 2026

Op verzoek gebruikt ook /blog dezelfde wave als /adverteren. De SVG tekent nu alleen het
donkere bovenvlak; de onderste zijde is werkelijk transparant. De donkere hero-achtergrond
eindigt bij het begin van de SVG, zodat het bestaande pagina-verloop onder de golf zichtbaar
blijft. Geen witte opvulstrook of nieuwe afbeelding/dependency.

De uitgelichte ribbon is een afgerond SMV-vlak met de bestaande ster en een klein, donker
omgevouwen hoekje aan de bovenrand, volgens de aangeleverde Tabler-referentie. De buitenkaart
knipt dat vouwtje niet af; de afbeeldingslink houdt zelf zijn ronde clipping. Logo, badge,
bewaaractie en inhoud behouden hun ruimte. Gewijzigd: de gedeelde section-wave, blogindex,
adverteren, vacaturekaart, app.css en deze frontend-/reviewdocumentatie.

### Gerichte PHP-regressies

72 geslaagd / 1057 assertions: PublicUiPolishTest, PublicPolishFeedbackTest, BlogTest en
PublicLayoutTest. De volledige suite uit hoofdstuk 5 is bij deze kleine visuele aanvulling
niet opnieuw uitgevoerd.

### Browser- en beeldcontrole

5 bestaande browserchecks geslaagd: blogfilters/paginering, gedeelde blog-/vacaturekaarten,
ribbon/badge/bewaaractie, headers/404 en contact/adverteren. Responsive controles omvatten
320/375/768/1024/1440 px. Daarnaast zijn /blog en /adverteren en de ribbon visueel bekeken
op 375 en 1440 px. Een aparte rastercontrole bevestigt alpha=0 onderaan de wave en
alpha=255 bovenaan. De ribbon steekt 3 px over de kaart, heeft 12 px ronde hoeken en een
zichtbare vouw; er is geen horizontale overflow of browser-/assetfout gevonden.
Tijdelijke beelden staan lokaal onder /tmp/smv127-visual-review.

### Laravel Pint

Geslaagd met --dirty --test.

### Vite-build en diff

npm run build geslaagd, 64 modules. git diff --check geslaagd; de kleine vervolgwijzigingen
zijn afzonderlijk vergeleken met de toestand vóór deze visuele feedback. Geen wijziging in
routes, database, authenticatie of deploymentprocedure. Geen commit, push of deployment.
