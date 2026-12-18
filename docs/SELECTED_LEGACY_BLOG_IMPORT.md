# Tien geselecteerde WordPress-blogs importeren

## Gedrag en selectie

Deze eenmalige, herhaalbare CLI-import voegt uitsluitend de tien goedgekeurde blogs
toe als **concept**. Hij publiceert niets en wijzigt de acht bestaande seederartikelen
niet. `DatabaseSeeder` en `BlogContentSeeder` roepen deze import niet aan.

| WordPress-ID | Artikel | Blogcategorieën | Functiegebieden |
| --- | --- | --- | --- |
| 61080 | De beste verkoper: praten of luisteren? | Sales, Persoonlijke Ontwikkeling | Sales, Accountmanagement |
| 61071 | Denken in salesfunnels | Sales, Marketing | Sales, Marketing, Business Development |
| 61021 | Echte KPI's | Sales, Marketing | Sales, Marketing |
| 61012 | Sollicitatiegesprek: wat zoeken salesmanagers? | Sollicitatietips, Carrière | Sales, Accountmanagement |
| 60981 | Terughoudend zijn met korting | Sales | Sales, Accountmanagement |
| 60936 | Kwalitatieve leads voor je funnel | Sales, Marketing | Sales, Marketing, Business Development |
| 4257 | Marketingbaan bij een topbedrijf | Carrière, Sollicitatietips | Marketing |
| 3954 | Marketing Manager worden? | Carrière, Marketing | Marketing |
| 3884 | Telesales tips voor beginners | Sales, Carrière | Sales |
| 3006 | Starten in sales | Sales, Carrière | Sales |

Volledige titels, slugs en tekst komen uit de CSV. Het manifest
`docs/data/selected_legacy_blogs.json` bevat de goedgekeurde categorieën, maximaal
vier getypeerde `blog`-tags per artikel en exacte functiegebieden. `Geen categorie`
en de letterlijke SQL-waarde `NULL` worden niet als termen geïmporteerd. De oorspronkelijke
WordPress-termen blijven in de importmetadata bewaard.

Blogcategorieën mogen vanuit de expliciete selectie worden aangemaakt. Functiegebieden
moeten al actief bestaan; ontbrekende of soft-deleted taxonomie blokkeert de uitvoering.
Sectoren, bedrijven en concrete vacatures worden niet gegokt of aangemaakt. De bestaande
publieke relevantielogica kan op de gekoppelde functiegebieden passende vacatures tonen.
Handmatige vacature-/bedrijfskoppelingen kunnen later in Filament.

## Herkomst, HTML en herhalen

Een nieuwe migratie voegt `blog_posts.legacy_wp_id` toe als optioneel uniek veld en
`legacy_import_metadata` als optionele JSON. Bestaande artikelen houden voor beide
velden `NULL`; de velden worden niet massaal invulbaar gemaakt in het model.

De import bewaart bronchecksums, oorspronkelijk publicatie-/wijzigingstijdstip,
bronslug, brontermen, afbeeldingsreferenties en uitvoerende beheerder. WordPress-datums
worden expliciet van `Europe/Amsterdam` naar UTC omgezet. De oorspronkelijke
publicatiedatum blijft op het concept staan; uitvoerdatum en importmetadata geven de
migratiedatum aan. Laravel's `created_at`/`updated_at` zijn de nieuwe recordtijdstippen.

Gemengde WordPress-tekst, Gutenberg-comments en Gmail/editor-divs worden naar alinea's
genormaliseerd. Interne H1's worden H2's omdat de publieke blogtemplate zelf een H1
heeft. Daarna wordt de bestaande `LimitedRichText`-sanitizer gebruikt: alinea's,
H2/H3-koppen, lijsten, nadruk en veilige links blijven bruikbaar; scripts, styles,
embeds, inline afbeeldingen en editorattributen worden verwijderd. De geselecteerde
export bevat geen inline afbeeldingen of shortcodes. Er worden geen nieuwe teksten
gegenereerd en de oudere artikelen worden niet stilzwijgend herschreven.

Bekende oude interne bloglinks worden omgezet naar relatieve `/blog/{slug}`-links.
De geselecteerde marketingbaan-post linkt daardoor rechtstreeks naar de nieuwe
Marketing Manager-blog. Externe links blijven extern.

Bij herhalen wordt een bestaand geïmporteerd WordPress-ID volledig overgeslagen,
ook na een handmatige titel-/slugwijziging, publicatie of soft delete. Covers en
taxonomie worden dan evenmin opnieuw gesynchroniseerd. De import herstelt of
overschrijft geen bestaande artikelen. Een losstaand bestaand artikel met dezelfde
slug of genormaliseerde titel, of een WordPress-ID zonder passende herkomst, blokkeert
de gehele uitvoering; het wordt niet automatisch overgenomen.

Een uitvoerlock voorkomt gelijktijdige runs van dit commando. Alle databasewijzigingen
van een poging zitten in één transactie. Bij een fout worden die teruggedraaid en
worden reeds succesvol gekopieerde covers uit die poging opgeruimd. Een proceskill of
bestandssysteemstoring kan nog losse mediabestanden achterlaten; controleer die bij een
dergelijke storing voordat je herhaalt.

## Voorbereiden op prelive en productie

Voer eerst op prelive uit. Gebruik daarna dezelfde code, CSV en selectie op productie.
Deze handleiding veronderstelt dat je in de Laravel-projectmap staat en dat `php` daar
de juiste CLI-versie gebruikt. Gebruik de normale deploymentprocedure en backup.
Voer geen `migrate:fresh` of algemene seeders uit op een bestaande omgeving.

1. Deploy de featurecode en voer de normale nieuwe migraties uit:

   ```bash
   php artisan migrate --force
   php artisan help legacy:migrate-selected-blogs
   ```

2. Zet de originele `smv-selected-blogs.csv` via je normale bestandsoverdracht in
   `storage/app/private/legacy/`. Het bronbestand blijft buiten Git en buiten `public/`.

   ```bash
   mkdir -p storage/app/private/legacy
   chmod 700 storage/app/private/legacy
   chmod 600 storage/app/private/legacy/smv-selected-blogs.csv
   sha256sum storage/app/private/legacy/smv-selected-blogs.csv
   ```

   Verwachte SHA-256:

   ```text
   88362e8382db1935a63c7ad73bb98ba21056bf732ca5e6c74a32c6055860cd6e
   ```

   Het standaardmanifest is al op deze exacte CSV vastgezet. Opnieuw opslaan in een
   spreadsheetprogramma kan de bytes wijzigen; wijzig de checksum niet om een
   onverklaard verschil te passeren.

3. Covers zijn optioneel. Geef met `--uploads-dir` de **lokale** WordPress-map
   `wp-content/uploads` of een lokale kopie daarvan op. De onderliggende jaar-/maandmappen
   moeten intact blijven. Het commando leest daaruit en kopieert passende bestanden
   naar de bestaande Media Library op disk `public`; de originelen blijven bestaan.
   Het volgt geen symlinks buiten die map en accepteert alleen geldige JPEG/PNG/WebP
   met een toegestane bestandsextensie, maximaal 5 MiB. Er worden geen URL's opgehaald.

   Gebruik `featured_image_path`, niet blind `featured_image_guid`: bij onder meer
   61012 en 3954 wijkt de daadwerkelijke bestandsnaam af van de GUID. Zorg dat de
   bestaande publieke storage-koppeling werkt. Zonder uploadmap of bij ontbrekende
   covers volgt een waarschuwing; de blogs kunnen wel als concept worden geïmporteerd.
   Als je zonder covers importeert, voeg je die daarna in Filament toe. Een herhaling
   vult ze niet alsnog aan, omdat bestaande artikelen volledig worden overgeslagen.

## Dry-run

Zonder `--execute` zijn er geen blog-, taxonomie- of mediawrites. Alleen het expliciet
gevraagde rapport wordt aangemaakt. Gebruik voor elk rapport een nieuw pad.

```bash
php artisan legacy:migrate-selected-blogs \
  storage/app/private/legacy/smv-selected-blogs.csv \
  --report=storage/app/private/legacy/blog-dry-run-01.json
```

Voeg desgewenst aan zowel dry-run als uitvoering toe:

```text
--uploads-dir=/absoluut/pad/naar/wp-content/uploads
```

Op een doelomgeving zonder eerdere blogimport verwacht je:

```json
{"ready": true, "counts": {"create": 10, "skip": 0, "blocked": 0}}
```

Op een omgeving met de acht bestaande seedartikelen blijven dat dus acht bestaande
artikelen plus tien geplande aanvullingen. Een rerun na import verwacht `create: 0`,
`skip: 10`, `blocked: 0`. Conflicten of ontbrekende functiegebieden leveren exitcode 1
en `ready: false`; voer dan niet blind opnieuw uit. Los het gemelde conflict gericht op.
De rapporten bevatten geen volledige bloginhoud of lokale mediapaden.

## Werkelijke import

Bepaal in Filament of via een gerichte read-only query het ID van de bestaande
admin/super-admin die als auteur moet worden vastgelegd. Er wordt geen gebruiker aangemaakt.

```bash
php artisan legacy:migrate-selected-blogs \
  storage/app/private/legacy/smv-selected-blogs.csv \
  --execute \
  --actor=BESTAAND_ADMIN_ID \
  --report=storage/app/private/legacy/blog-import-01.json
```

Vervang `BESTAAND_ADMIN_ID` door het echte numerieke ID. Voeg dezelfde `--uploads-dir`
toe als bij de dry-run als je covers wilt meenemen. Het commando heeft bewust geen
publicatieoptie. Exitcode 0 betekent dat de controle/import geslaagd is, inclusief
eventuele toegestane cover-/redactiewaarschuwingen. `created` geeft het aantal nieuwe
concepten uit deze poging aan. Als de rapportwrite na een geslaagde import mislukt,
blijven stdout en de database bepalend; een nieuwe dry-run laat de tien skips zien.

## Redactie en publicatie

Open de tien concepten in Filament en controleer tekst, excerpt, categorieën, tags,
functiegebieden en cover. De vier oudere artikelen vragen expliciet actualiteitscontrole.
Er zijn ook brede of stellige uitspraken in de bron, bijvoorbeeld over diploma's en
competenties; dit commando neemt de brontekst over zonder die inhoudelijk goed te keuren.

Controleer de onderlinge afbakening: funnelproces versus leadgeneratie, en
sollicitatieverwachtingen van salesmanagers versus de bestaande blog over opvallen.
Koppel alleen inhoudelijk passende en daadwerkelijk beschikbare vacatures/bedrijven.
Publiceer na die controle via de bestaande statuskeuze. De oorspronkelijke
publicatiedatum blijft behouden. Controleer vervolgens de `/blog/{slug}`-pagina,
afbeelding, metadata, interne links, sitemap en zichtbaarheid van gerelateerde vacatures.

## Redirects na publicatie

`docs/data/selected_legacy_blog_redirect_candidates.csv` bevat dertien **voorstellen**:
de tien aanvullingen en de drie nog ontbrekende mappings voor de bestaande
social/e-mail-, sollicitatie- en churnblogs. De vier reeds aanwezige artikelregels
worden niet gedupliceerd. Deze feature activeert geen redirects naar nog private concepten.

Controleer eerst het echte oude permalink en een publieke HTTP 200-bestemming. Neem
daarna alleen de bevestigde mappings op in `docs/data/redirects.csv` en de bestaande
exacte Apache-regels vóór slashnormalisatie. Gebruik dezelfde GET/HEAD-beperking,
behandel beide slashvarianten en behoud querystrings. Redirect direct naar de
uiteindelijke `/blog/{slug}`-bestemming; geen ketens of algemene homepage-redirect.
Een WordPress-GUID is geen bewijs van een publiek permalink. Test de aangevulde
regels daarna met `python3 tests/Smoke/legacy_redirects.py https://jouw-canonieke-host`.

## Lokale verificatie

De featuretests gebruiken synthetische CSV's, in-memory SQLite en fake mediaopslag.
Ze controleren dry-run zonder writes, selectie/checksum, conflictsituaties, volledige
database-rollback, mediaherkomst, herhalen na redactionele wijzigingen en soft delete,
beheerderautorisatie, UTC-conversie, HTML-normalisatie en het uitvoerlock.
De originele CSV hoort niet als testfixture of artikelkopie in Git.

```bash
php artisan test tests/Feature/SelectedLegacyBlogMigrationTest.php \
  tests/Feature/BlogContentSeederTest.php \
  tests/Feature/BlogRelevantVacanciesTest.php \
  tests/Feature/BlogTest.php
```

Gecontroleerd op 18 december 2026 in een geïsoleerde lokale omgeving:

- 20 nieuwe importtests, 97 assertions; de gerichte blogset omvat 51 tests en 318 assertions.
- Volledige suite: 967 tests, 6.147 assertions, exitcode 0 en geen testfouten.
  De checkout heeft geen `.env`; Laravel/PHPUnit meldt daardoor waarschuwingen
  (910 warning-tests, 57 passed in de volledige uitvoer). Een tijdelijke testsleutel
  is alleen als procesvariabele meegegeven; er is geen `.env` aangemaakt of aangepast.
- Pint en `git diff --check` slagen; de bestaande acht blogroutes zijn intact.
- De echte CSV is in een aparte in-memory SQLite-database naast de acht seedblogs
  gecontroleerd: dry-run `10 create / 0 blocked`, uitvoering tien concepten, totaal
  achttien artikelen, acht bestaande artikelen ongewijzigd. Een herhaling geeft tien
  skips. Bij alle tien artikelen is de leesbare brontekst behouden na normalisatie,
  vergeleken na het weglaten van HTML-opmaak en witruimte.
- Echte WordPress-covers en externe doelomgevingen zijn niet benaderd. De mediakopie,
  padbegrenzing en foutopruiming zijn met lokale synthetische afbeeldingen getest.
