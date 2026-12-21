# SMV-129 bedrijfslogo's en vacaturemedia

Bedrijfslogo's en bedrijfsomslagen gebruiken de bestaande Spatie-collecties
`logo` en `cover`. De publieke profielpagina en vacaturesidebar gebruiken
dezelfde logoweergave. `circle` is de standaard. `wide` houdt een liggend
logo volledig zichtbaar op wit. De uploadbestanden en bestaande mediarecords
blijven behouden. Nieuwe persistente uploads naar deze collecties en naar
`vacancy-cover` gebruiken de publieke disk. Livewire kan tijdelijke uploads
in zijn bestaande tijdelijke opslag bewaren vóór het formulier wordt opgeslagen.

De promotiebanner- en bloguploads hadden in Filament geen expliciete disk en
konden via `FILESYSTEM_DISK=local` op de private disk uitkomen. De
promotiebannercollectie kiest nu expliciet `public`. De blogcollectie valt
buiten SMV-129. De productieopslag is niet uitgelezen.

De vacaturecollectie `vacancy-cover` accepteert één JPEG, PNG of WebP tot 5 MB.
Een gewone inhoudswijziging of bronwijziging behoudt de geüploade afbeelding.
Een nieuwe upload vervangt de bestaande cover. De promotiebanner heeft een
eigen collectie en blijft afzonderlijk beheerd.

| Bron | Volgorde |
| --- | --- |
| Automatisch kiezen | Vacaturecover → bedrijfslogo → bedrijfscover → beginletter |
| Eigen vacatureafbeelding | Vacaturecover → bedrijfslogo → bedrijfscover → beginletter |
| Bedrijfslogo gebruiken | Bedrijfslogo → vacaturecover → bedrijfscover → beginletter |
| Bedrijfscover gebruiken | Bedrijfscover → vacaturecover → bedrijfslogo → beginletter |
| Bestaande weergave (lege bron) | Vacaturecover → bedrijfscover → bedrijfslogo → beginletter |

De lege bron behoudt voor bestaande rijen de oude prioriteit op de homepage en
in het vacatureoverzicht. Compacte cards volgen voortaan dezelfde regel. Als
een bestaand bedrijf beide beelden heeft, kan zijn compacte card daardoor de
bedrijfscover tonen. Nieuwe vacatures krijgen `auto`. Legacy-URL's in de
bedrijfsvelden blijven beschikbaar via de bestaande resolver. Een ontbrekend
vacaturecoverbestand en een cover op een andere disk worden overgeslagen.

## Hostinger-release

Maak volgens de bestaande backup/restoreprocedure eerst een databasebackup en
bewaar de actieve build. Gebruik de geverifieerde SSH-alias en PHP 8.3 CLI.
Volg de procedure na handmatige review en merge. [SMV-074](SMV_074_PRODUCTION_CUTOVER.md)

1. Haal lokaal de gemergde `main` op, controleer de releasecommit en bouw de assets.

   ```bash
   git switch main
   git pull --ff-only
   npm ci
   npm run build
   ```

2. Voer op Hostinger in de Laravel-root de Git-update uit. Controleer vooraf
   dat de werkboom schoon is en dat de werkboom en het lokale buildcommit gelijk
   zullen zijn. Gebruik voor alle Artisan-commando's de geverifieerde PHP 8.3 CLI.

   ```bash
   cd /home/u478168778/domains/salesenmarketingvacatures.nl/smv
   git status --short --branch
   php artisan down
   git pull --ff-only origin main
   php artisan migrate:status
   php artisan migrate --force
   ```

   Controleer bij `migrate:status` vooraf welke migraties openstaan. Deze release
   voegt `2026_12_21_120000_add_public_media_display_settings` toe. Controleer
   na afloop dat die migratie is uitgevoerd.

3. Synchroniseer lokaal alleen de Vite-build naar beide bestaande locaties.
   Stel `SMV_DEPLOY_HOST` in op de geverifieerde SSH-alias. Controleer eerst
   beide kopieerselecties met `rsync -azn --itemize-changes`.

   ```bash
   rsync -az public/build/ "${SMV_DEPLOY_HOST}:/home/u478168778/domains/salesenmarketingvacatures.nl/smv/public/build/"
   rsync -az public/build/ "${SMV_DEPLOY_HOST}:/home/u478168778/domains/salesenmarketingvacatures.nl/public_html/build/"
   ```

4. Controleer op de host dat de actieve webroot de bestaande publieke
   `storage`-koppeling gebruikt. Vernieuw vervolgens de caches en open de site.

   ```bash
   php artisan optimize:clear
   php artisan optimize
   php artisan up
   ```

5. Open de homepage, `/vacatures`, een bedrijfsprofiel en een vacaturedetail
   met gerelateerde vacatures. Controleer een bestaande importvacature en een
   legacyvacature. Controleer afbeeldingsresponses vanuit de actieve webroot,
   de sidebar op mobiel en de bestaande sollicitatielink. Open in Filament een
   bedrijf met logo en cover en controleer de weergave- en bewerkpagina.
