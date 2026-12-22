# SMV-132 — VNOM-taxonomie en social sharing

Review op 22 december 2026. De werkboom was schoon bij aanvang. `feature/smv-132-taxonomy-and-seo-polish` is aangemaakt vanaf opgehaalde `origin/main` (`d7b9b10`), met SMV-131 geïntegreerd via `a81c908`. De publieke feed en website zijn alleen uitgelezen. De opgeslagen productiemapping, preview en database zijn niet uitgelezen of gewijzigd.

## Importeerarchitectuur en geconstateerd gedrag

`DestinationRegistry` bevat de bestaande getypeerde doelen. `ImportMapper` vertaalt de bronvelden en `ImportRecordValidator` laat `TaxonomyResolver` per type de bronwaarde oplossen. `ImportTaxonomyMapping` bewaart expliciete bronaliases per bron en taxonomietype. `Category` gebruikt stabiele slugs per type. De unieke sleutel op de vacaturepivot voorkomt dubbele relaties.

Filament gebruikt `ImportPreview` voor maximaal 25 records. Onopgeloste taxonomie maakt een verder geldig record **Actie vereist**. De runner slaat zo'n record over. Bij geverifieerde snapshotreconciliatie kan één onopgelost record de hele run als onvolledig markeren voordat vacatures worden bijgewerkt of als ontbrekend worden aangemerkt. Dat verklaart hoe de gemelde 25 meldingen kunnen ontstaan. Het precieze aandeel Sector en Ervaring in die productiepreview is niet bevestigd.

Vóór deze wijziging verving de runner bij een geldig record de relaties van ieder gemapt type, ook bij een leeg bronveld. Daardoor kon een handmatige categorie van hetzelfde type verdwijnen. De nieuwe bronoptie **Bestaande categorieën behouden** (`taxonomy_sync: append`) voegt alleen opgeloste relaties toe. Herhaalde toevoegingen zijn idempotent. De bestaande vervangingssemantiek blijft actief voor bronnen die de optie niet kiezen. Zonder eigendomsinformatie kunnen een oude bronrelatie en een handmatige relatie niet betrouwbaar van elkaar worden onderscheiden. In de aanvullende modus blijven beide staan wanneer een bronalias later wijzigt.

## VNOM-bronwaarden en mapping

De publieke XML bevatte 50 geselecteerde Sales/Marketing-records. De bestaande OR-selectie op `function` blijft gelden. `identifier` blijft de bronreferentie, binnen dezelfde bestaande ImportSource. De fixtures bevatten dezelfde XML-velden en de regressietest oefent alle aangetroffen ervaringsklassen via de normale mapping uit.

| Bronveld | Waarde in geselecteerde records | Bestemming en categorie |
| --- | --- | --- |
| `function` | `Sales` 48, `Marketing` 2 | `taxonomy.function_area` → bestaande Sales en Marketing. Dit veld blijft ook het selectieveld. |
| `category` | `Office` 50 | `taxonomy.sector` → Office, slug `office`. Beheerder maakt deze alleen aan als geen actieve passende sector bestaat. |
| `experience` | `< 1 jaar` 2 | `taxonomy.experience` → Minder dan 1 jaar. Slug `minder-dan-1-jaar`. Expliciete alias houdt het vergelijkingsteken. |
| `experience` | `1 tot 3 jaar` 36 | `taxonomy.experience` → 1 tot 3 jaar. |
| `experience` | `3 tot 5 jaar` 7 | `taxonomy.experience` → 3 tot 5 jaar. |
| `experience` | `> 5 jaar` 5 | `taxonomy.experience` → Meer dan 5 jaar, slug `meer-dan-5-jaar`. Expliciete alias houdt het vergelijkingsteken. |
| `education` | `MBO` 33, `HBO` 17 | `taxonomy.qualification` → bestaande MBO/HBO. |
| `jobtype` | `Loondienst` 49, `Werken & leren` 1 | `taxonomy.employment_type` → bestaande Loondienst. `Werken & leren` blijft ter beoordeling. |

De Office-categorie is onafhankelijk van Zakelijke dienstverlening. De ervaringsjaren bestaan naast Starter, Junior, Medior en Senior. Zij leggen geen senioriteit vast. SMV-131 blijft `employmentType` weglaten bij uitsluitend Loondienst. [Publieke VNOM XML](https://www.vnom.nl/feeds/jobs.xml).

## Goedkeuring in Filament

1. Open de bestaande bronmapping en kies **Preview**. De sectie **Taxonomie vraagt aandacht** toont unieke combinaties van taxonomietype en bronwaarde, met een voorstel en eventuele bestaande categorie. De exacte VNOM-voorstellen voor ervaringsjaren komen uit `config/imports.php` aangepast. Herkomst, JSON en ingekort bronrecord blijven beschikbaar in inklapbare details.
2. Kies **Beoordelen**. Selecteer een passende categorie van hetzelfde type en klik **Koppelen**. Een ondubbelzinnige bestaande categorie wordt voorgeselecteerd. Bestaande rechten op koppelen blijven gelden.
3. Is de categorie nieuw, bevestig als admin of super-admin **Nieuwe categorie aanmaken**. De categorie en bronalias worden samen opgeslagen. De actie hergebruikt een passende actieve categorie. Bij een ambigu resultaat of een gearchiveerde categorie vraagt het formulier een andere keuze. Preview en import schrijven geen categorieën of aliases.
4. De preview vernieuwt na opslag. De resolver probeert expliciete bronaliases eerst en zoekt daarna een exacte, ondubbelzinnige naam of slug binnen het juiste type. Casing en interne witruimte worden genormaliseerd. Vergelijkingstekens worden in bronaliases behouden. Een bulkgoedkeuring is niet toegevoegd.

## Veilige VNOM-aanvulling na deployment

1. Controleer de exacte bestaande VNOM-bron en mapping. Leg een actuele back-up vast. Als automatische runs aanstaan, pauzeer ze zolang mapping en voorstellen worden beoordeeld.
2. Zet **Bestaande categorieën behouden** aan bij de bestaande importbron. Laat de selectie op `function`, identiteit `identifier`, publicatiebeleid en snapshotinstellingen staan. Bewerk de bestaande mapping en voeg vier directe velden toe: `category → taxonomy.sector`, `experience → taxonomy.experience`, `education → taxonomy.qualification` en `jobtype → taxonomy.employment_type`. Behoud `function → taxonomy.function_area`.
3. Controleer in Preview dat de getypeerde doelen correct zijn en keur Office en de ervaringswaarden expliciet goed. Bestaande MBO, HBO, Sales, Marketing en Loondienst kunnen exact worden gematcht. Controleer ook bestaande expliciete aliases, omdat die voorgaan op een exacte naam. Koppel Office expliciet aan Office als een oude alias naar een andere sector wijst. Beoordeel `Werken & leren` met de bron- of redactieverantwoordelijke voordat je daar een alias voor vastlegt.
4. Voer de read-only dry-run uit op de bestaande mapping-ID, bij voorkeur eerst in een geautoriseerde replica. Deze controle gebruikt de bestaande reader, selectie, mapping en validator, bekijkt alle geselecteerde records en toont de categorieën die per bronreferentie zouden worden toegevoegd. Een onbekende identiteit, mappingfout of onopgeloste waarde blijft zichtbaar als overgeslagen. Dubbele bronreferenties blokkeren de aanvulling.

   ```bash
   php artisan imports:backfill-taxonomy <mapping-id>
   ```

5. Na beoordeling kan de beheerder dezelfde opdracht op productie uitvoeren met het exacte droge-runkenmerk. Pas alleen een plan toe dat met dezelfde bronmapping en actuele gegevens overeenkomt.

   ```bash
   php artisan imports:backfill-taxonomy <mapping-id> --apply=<dry-runkenmerk>
   ```

   De opdracht brengt onder het normale slot van de importbron alleen ontbrekende categorieën aan bij bestaande importvacatures. Zij schrijft geen vacaturevelden, broninstellingen, publicatie-, commerciële of aanmeldgegevens, en start geen reconciliatie of reguliere importhistorie. Een gedeeltelijke feed kan daardoor alleen een deel aanvullen. Een volgende identieke dry-run geeft nul nieuwe koppelingen. Door de gewijzigde stand is het eerste kenmerk na toepassing niet opnieuw toepasbaar.
6. Geef pas daarna toestemming voor een reguliere herimport als ook de overige effecten daarvan gewenst zijn. Een reguliere run kan bronvelden en lifecycle bijwerken, nieuwe records aanmaken en, bij geverifieerde snapshots, ontbrekende vacatures afhandelen. Bekijk de onopgeloste waarden en de intakebeveiliging eerst, en hervat pas daarna automatische runs. De aparte taxonomieopdracht is de veilige route als de wijziging uitsluitend over categorieën gaat.

## Open Graph en metadata

De publieke layout behoudt de bestaande canonical, robots, SEO-titel en Open Graph-basis. De live homepage, vacature-, bedrijfs- en blogoverzichten en een blogdetail gaven 200 met de vier Open Graph-basistags. Afbeeldings- en Twitter-tags ontbraken in die steekproef. Naast `og:image` en `og:image:alt` stuurt de layout nu `twitter:card=summary_large_image` en `twitter:image`. Vacatures en bedrijven zonder bruikbare beschrijving krijgen een pagina-specifieke fallback. Voor blogs krijgt inhoud voorrang wanneer de samenvatting leeg is. De bestaande JobPosting-, BlogPosting- en Organization-blokken worden hergebruikt.

De bestaande SMV-brandafbeelding `public/images/smv_profile.png` is gecentreerd op een wit canvas van 1200×630 en opgeslagen als `public/images/smv-social.jpg`. De publieke keuzevolgordes zijn eigen blogafbeelding → brand, vacaturecover → bedrijfscover → brand, en bedrijfscover → brand. De bestaande SMV-129-resolvers blijven de bron voor media. Geüploade covers worden gecontroleerd op een fysiek bestand, minimaal 300×150 en een verhouding van minimaal 1,3. Expliciet ingestelde legacycover-URL's hebben geen lokale dimensiemetadata. Tijdens webrequests worden externe afbeeldingen niet opgehaald. Logo's worden niet gekozen als social image. Lokaal opgeslagen media gebruiken het publieke HTTPS-pad en oude prelive-media-URL's vallen buiten de metadata. Normale zichtbaarheid, canonicals, sitemap en redirects blijven via de bestaande routes en scopes lopen.

## Gewijzigde bestanden

- Voor mapping en goedkeuring zijn `app/Imports/Validation/{TaxonomyResolver,ImportRecordValidator,ApproveTaxonomyMapping}.php`, `app/Models/{ImportTaxonomyMapping,ImportSource}.php`, `app/Policies/CategoryPolicy.php`, `config/imports.php`.
- De aanvullende bronmodus staat in `app/Imports/VacancyImportRunner.php`, `app/Console/Commands/BackfillImportTaxonomy.php`, `app/Filament/Resources/ImportSources/ImportSourceForm.php`.
- De beheerpreview gebruikt `app/Filament/Resources/ImportMappings/Pages/PreviewImportMapping.php` en `resources/views/filament/import-mappings/preview.blade.php`.
- De publieke metadata staat in `app/Support/Seo/{SocialImage,StructuredData}.php`, de vacature-, bedrijfs- en blogcontrollers, `resources/views/layouts/public.blade.php`, `resources/views/vacancies/show.blade.php`, `public/images/smv-social.jpg`.
- De regressies zijn toegevoegd aan de bestaande import-, VNOM- en publieke mediatests. De werkwijze staat in `docs/IMPORTS.md`, `docs/SEO.md` en dit reviewdocument.

## Tests en resterende beslissingen

De regressies testen onder meer idempotentie, permissies, bron- en typescoping, menselijke taxonomieën binnen hetzelfde type, originele vacaturevelden en credits, Loondienst zonder `FULL_TIME` en de social-mediafallback met ontbrekende, te smalle en prelive-media. `npm run build` is geslaagd. De gerichte import-, SEO- en mediarun slaagde met 140 tests en 993 assertions. De volledige PHP 8.3-suite slaagde met 1.125 tests en 7.703 assertions. Pint op de gewijzigde PHP-bestanden en `git diff --check` slaagden. De tests gebruiken SQLite. Productie-MariaDB is niet gewijzigd.

- De eigenaar van de bron moet nog bepalen welke SMV-categorie past bij `Werken & leren`.
- Controleer de feitelijk opgeslagen productiemapping, de aanwezige categorieën en alle actieve uitvoerinstellingen. De publieke feed kan die gegevens niet bevestigen.
- Test op productie na deployment of het nieuwe JPEG-bestand HTTP 200 geeft en social previewcaches het kunnen ophalen. Controleer handmatig een vacature met cover, een bedrijf met uitsluitend een logo en een blog met eigen afbeelding.

## Deployment

Deploy na review en merge via `git pull --ff-only origin main` in de bestaande Laravel-root en ververs Laravel-caches. Er is geen migratie, Composer-wijziging of automatische datataak nodig. `public/images/smv-social.jpg` is een rechtstreeks publiek, via Git meegenomen bestand. Als Hostinger de afbeeldingen uit een aparte `public_html/images` serveert, plaats het nieuwe bestand ook daar. Neem Vite-assets alleen mee via de bestaande gecontroleerde rsync-procedure als de geverifieerde releasebuild andere output heeft dan het uitgerolde manifest. Controleer geen van deze stappen door een bestaande productie-import te starten.
