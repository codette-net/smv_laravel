# SMV-131 — SEO-review na livegang

Audit op 21 december 2026. De overstap op 18 december en de twee Search Console-meldingen van 19–20 december zijn gemeld door de beheerder. De featurebranch `fix/SMV-131-post-launch-seo` start op `6704547`, identiek aan de opgehaalde `origin/main`. SMV-129 (`41894e7`, merge `35178ef`) en SMV-130 waren aanwezig. De Git-werkboom was schoon bij aanvang.

## Architectuur en prioriteit

De publieke Blade-layout levert één HTML-canonical, robots, titel, beschrijving en Open Graph. Controllers bepalen canonicals voor actuele routes, filters en paginering. De sitemap gebruikt dezelfde publieke vacature- en bedrijfsselecties als de routes, plus gepubliceerde bloginhoud en bezette archieven. `StructuredData` levert JobPosting op vacaturedetail, Organization op bedrijfsdetail en BlogPosting op blogdetail. De expliciete migratieregels worden vóór slash-normalisatie toegepast in `public/.htaccess`.

| Prioriteit | Bewijs | Bevinding en wijziging |
| --- | --- | --- |
| Kritiek voor canonicalisatie | Live geeft `https://salesenmarketingvacatures.nl/vacatures` 200 met een eigen non-www-canonical. Beide sitemap-hosts serveerden een eigen set van 160 URL's. | De productie-alias krijgt 301 naar HTTPS-www, inclusief pad en query. Bestaande legacy- en slashregels nemen op deze alias direct het einddomein mee. Andere HTTP-methodes krijgen op de alias een methodebehoudende 308. De Hostinger-edge handelt HTTP eerder af. |
| Kritiek voor geschiktheid voor Google Jobs | De oude constructor gaf onvoorwaardelijk JobPosting terug op publieke details. De beschrijving werd afgevlakt. Locatie kon uit advertentiedata komen zonder land en de sollicitatieroute werd niet gecontroleerd. | Gebruik dezelfde veilige HTML als de vacaturepagina. Laat het blok weg bij ontbrekende verplichte gegevens, onvoldoende locatiebewijs of een onbruikbare sollicitatiebestemming. De HTML-pagina en haar indexering volgen de bestaande publicatieregels. |
| Aanbevolen verbetering | De oude constructor had geen `employmentType`-property. De GSC-melding over ontbrekend dienstverband past bij de Laravel-code. De GSC-voorbeelden en crawldatums zijn nodig om de concrete melding te herleiden. | Vertaal alleen exacte slugs uit het bestaande `employment_type`. Voer de audit per gepubliceerd record uit en vul alleen bevestigde typen aan. |
| Aanbevolen verbetering | Live waren de homepagezoekresultaten en bedrijfsfilters indexeerbaar. `/vacatures?page=99999` gaf 200 met een eigen indexeerbare canonical. | Home- en bedrijfsfilters krijgen `noindex, follow` en hun schone canonical. Schone overzichtspagina's buiten de geldige paginareeks geven 404. Geldige blog-, categorie- en tagpaginering houdt de bestaande canonicals. |
| Verwacht gedrag | `/vacature/hcs_account-manager/` geeft live 301 naar `/vacatures/hcs_account-manager`, gevolgd door 404. De beheerder bevestigt dat legacyrecord 60246 is vervuld. | De bestemming blijft 404 en staat buiten de sitemap. De bestaande regel en smoke accepteren die uitkomst. Een directe 410 kan later worden beoordeeld. |
| Verwacht gedrag | Filters, trackingparameters, expliciete slashvarianten en sommige oude routes kunnen alternatieve URL's opleveren. | Goede alternatieven horen niet afzonderlijk in de index. Het Search Console-label op zichzelf geeft geen aanwijzing om die URL's indexeerbaar te maken. |

## JobPosting-propertymatrix

Gecontroleerd tegen [Google Search Central — JobPosting](https://developers.google.com/search/docs/appearance/structured-data/job-posting).

| Property | Google-classificatie | SMV-beleid |
| --- | --- | --- |
| `@context`, `@type` | JSON-LD-identificatie | `https://schema.org` en `JobPosting`, één blok op een geschikt detail. |
| `title` | Verplicht | De zichtbare functietitel. Titels met salaris, plaats of OTE vragen bronredactie als die tekst geen onderdeel van de functietitel is. |
| `description` | Verplicht | Dezelfde gesaniteerde HTML als de pagina. Lege inhoud en beschrijvingen die alleen de titel herhalen komen niet in aanmerking. |
| `datePosted` | Verplicht | Opgeslagen publicatiedatum in ISO 8601. Controleer of bronpublicatiedatum en SMV-publicatiedatum voor historische records overeenkomen. |
| `hiringOrganization` | Verplicht | De naam van het publieke vacaturebedrijf. De publieke bedrijfs-URL is de SMV-profielpagina. Bevestigde externe profielverwijzingen kunnen als `sameAs` verschijnen. Het logo blijft op het bedrijfsprofiel. Voor opname in JobPosting moet de weergave aan Googles afbeeldings- en verhoudingsvoorwaarden kunnen worden getoetst. |
| `jobLocation` | Verplicht voor fysieke vacatures, conditioneel voor remote | `Place` met `PostalAddress`, een werkplaats en werkland. Expliciete werkplekvelden gaan voor. Een gecontroleerde standplaats kan de configureerbare landfallback krijgen volgens de regels hieronder. |
| `jobLocationType`, `applicantLocationRequirements` | Conditioneel voor volledig remote | `TELECOMMUTE` met `Country: Netherlands` vereist een expliciete publieke verklaring van volledig remote werken en uitsluitend Nederlandse werktoelating. Bij hybride werk wordt een betrouwbare fysieke locatie gebruikt. |
| `validThrough` | Verplicht bij bekende afloop | De vroegste van sollicitatiedeadline en publicatieverval, als ISO 8601-tijdstip. Open einde zonder datum laat de property weg. |
| `employmentType` | Aanbevolen | Exacte vertaling van expliciet toegewezen categorieën. Een type wordt tekst, meerdere unieke types worden een array. |
| `identifier` | Aanbevolen | Een unieke vacature-ID van de werkgever ontbreekt als algemeen betrouwbaar gegeven. Een platform-ID, WordPress-post-ID of opaque feed-ID is daarvoor onvoldoende. |
| `baseSalary` | Aanbevolen | Alleen daadwerkelijk basissalaris uit de salarisvelden, met positieve grenzen en geldige periode en valutacodeformaat. Feedrecords vereisen expliciete basis voor aangeboden uren of FTE. FTE verschijnt alleen bij expliciet uitsluitend fulltime. |
| `directApply` | Aanbevolen | Weggelaten. Een geldige bestemming is nodig voor geschiktheid, terwijl de door Google bedoelde korte sollicitatiereis afzonderlijk moet worden vastgesteld. |
| `url` | Aanvullende Schema.org-property | De Laravel-detailcanonical, zonder externe apply- of bron-URL. |
| `educationRequirements`, `experienceRequirements`, `experienceInPlaceOfEducation` | Optionele Google-bèta | Geen betrouwbare directe vertaling van de generieke SMV-taxonomie naar de gespecificeerde referenties en duur. |

### Dienstverbandmapping en bronnen

| Categorie-slug | Google-waarde |
| --- | --- |
| `fulltime`, `full-time` | `FULL_TIME` |
| `parttime`, `part-time` | `PART_TIME` |
| `freelance`, `zzp`, `contractor` | `CONTRACTOR` |
| `tijdelijk`, `temporary` | `TEMPORARY` |
| `stage`, `intern`, `internship` | `INTERN` |
| `vrijwilliger`, `vrijwilligerswerk`, `volunteer` | `VOLUNTEER` |
| `per-diem` | `PER_DIEM` |
| `overig`, `other` | `OTHER` |
| `loondienst`, onbekend, leeg of categorie van een ander type | Property weglaten als er geen andere geldige categorie gekoppeld is. |

Handmatige en legacy-redactie gebruiken dezelfde meervoudige categorierelatie en Filament-typevalidatie. De vacaturedetailcontroller laadt deze categorieën vooraf. Feedimports koppelen categorieën via getypeerde, beoordeelde bronaliases. VNOM SMV-039 koppelt in de vastgelegde configuratie functiegebied en laat `Loondienst` ongemapt. Hieruit volgt geen voltijdtype. De Orange Career-compensatiefixture levert genormaliseerd salaris, zonder bevestigde dienstverbandalias of salarisbasis. De legacy dry-run maakte concepten en kende geen willekeurig dienstverband toe. De generator deelt één mapping voor deze paden. Filament toont een lege keuze als ‘Niet opgegeven’ en biedt velden voor de werkelijke werkplaats en het werkland.

### Nederlandse werkcontext en feedstandplaatsen

- `config/seo.php` bevat de centrale fallback `SEO_DEFAULT_WORK_COUNTRY=NL` en de gecontroleerde plaatsnamen per land. Een andere of lege instelling zonder bijbehorende gecontroleerde plaatsen schakelt deze fallback uit. Een expliciete landcode van de werkplaats heeft voorrang, ook bij buitenlands werk. Bij ontbrekend werkland kan de fallback alleen gelden voor een bekende plaats en zonder een expliciete afwijkende aanwijzing in land, advertentieplaats of zichtbare werkcontext. Er wordt niets naar de database geschreven.
- Bij handmatige vacatures kan het opgeslagen locatieveld als werkplaats dienen. Een gecontroleerde feed krijgt dat recht alleen via zijn exacte importbronslug in `feed_location_is_workplace`. Een eventuele gekoppelde advertentielandcode geldt alleen als onderdeel van die bevestigde locatie en bij een plausibele land-plaatscombinatie. Een ongeverifieerde feed of legacybron gebruikt de specifieke werkplekvelden. Een presentatieplaats zoals `Overal`, een generieke regiobenaming of bijvoorbeeld `Zuid-Holland` wordt nooit een fysieke locality.
- **VNOM.** De vastgelegde mapping vertaalt XML `city` naar `vacancy.location`. In de publieke bron stonden 50 geselecteerde Sales/Marketing-records, allemaal met `country=Nederland`; de fixtures bevestigen dezelfde veldbetekenis. De configuratie staat het bestaande standplaatsveld toe voor de bron met slug `vnom`, maar een provincie wordt hierdoor geen plaats. Controleer de daadwerkelijke opgeslagen productieslug en mapping vóór release. Behoud bevestigde buitenlandse bronlanden als expliciet werkland als de feed later breder wordt.
- **Orange Career.** De publieke Indeed XML bevatte negen regels met `city`, `state` en `country=Netherlands`. In drie beschrijvingen kwam de opgegeven plaats terug. Deze steekproef bevestigt geadverteerde geografie, maar de opgeslagen productiebron en de betekenis van het veld als fysieke werklocatie voor alle records zijn onbevestigd. Gebruik waar aantoonbaar de bestaande `workplace_city` en `workplace_country`, of voeg na broncontrole de exacte importbronslug toe aan de centrale instelling. De oude JSON heeft een andere structuur.
- **Volledig remote.** Gebruik in de zichtbare vacaturetekst, alleen als dit klopt, de twee zinnen ‘Deze functie is volledig remote. Je werkt uitsluitend vanuit Nederland.’ De variant ‘100% remote’ is toegestaan. Een remote-label zonder bevestigde tekst levert geen JobPosting op. Expliciete fysieke aanwezigheid, conflicterende landen en herkende internationale toelating blokkeren remote-markering. Hybride werk gebruikt de fysieke locatie. De NL-landfallback bepaalt nooit remotetoelating.

### Actieve vacatures per bron

De live HTTPS-www-sitemap bevatte 67 vacaturedetails en geen HCS-detail. Dat is een openbaar totaal, zonder herkomst- of geschiktheidsgegevens. De productionele uitsplitsing naar VNOM, Orange Career, handmatig en legacy is niet vastgesteld. De Hostinger SSH-sessie strandde vóór authenticatie en er was geen geautoriseerde database-export. De publieke feeds zijn bronmomentopnamen en kunnen actieve SMV-records noch de opgeslagen metadata vervangen.

Het read-only commando telt per bron actieve records binnen de bestaande datum- en vervullingsgrenzen. Bij een niet-publiek bedrijf valt een actieve vacature binnen de totaalregel en onder ‘JobPosting nee’. De tabel geeft wel/niet geschikt, onbevestigd werkland, ontbrekende werkplaats, onbevestigd volledig remote werken, ontbrekend dienstverband, ongemapt dienstverband en ontbrekende/ongeldige sollicitatiebestemming. Een vacature kan in meerdere gegevenskolommen meetellen. Leeg of ongemapt dienstverband alleen verhindert JobPosting niet. Afwijkende importbronnen blijven zichtbaar onder hun eigen slug. De uitsplitsing is met vier lokale bronfixtures gecontroleerd.

### Compensatie en lifecycle

- Een `MonetaryAmount` bevat de bronvaluta en een `QuantitativeValue`. `unitText` behoudt `HOUR`, `DAY`, `WEEK`, `MONTH` of `YEAR`. Twee verschillende grenzen geven `minValue` en `maxValue`. Twee gelijke grenzen geven `value`. Een enkele grens is volgens het publieke label ‘vanaf’ of ‘tot’ en blijft buiten JSON-LD. De freelancevelden `rate_*` blijven onafhankelijk van werknemersloon.
- SMV-126 bewaart oorspronkelijke eenheden en verwerkt de Orange Career-waarden met expliciet numeriek formaat, waaronder €4.000–€4.750 per maand. De 100×-regressie kwam van foutieve verwerking van `.00`. SMV-127/130 vergelijken bedragen voor het publieke zoekfilter, met onder meer jaarsalaris als maandvergelijking. De schema-uitvoer leest de opgeslagen waarden en voert die zoekconversie niet uit. De fixture is geen bevestiging van historische productiebedragen of van welke bedragen OTE omvatten.
- Alleen actieve, gestarte, ongevulde vacatures binnen sollicitatie- en publicatietermijn en met een publiek bedrijf krijgen een 200-detail. Concept, beoordeling, toekomst, gevuld, verlopen, gesloten en verborgen bedrijf geven 404 en vallen uit sitemap en JobPosting. Publieke vacatures met datagaten blijven bereikbaar en kunnen in de gewone webindex en sitemap blijven. De Symfony HTML-sanitizer blijft de bron voor de zichtbare inhoud en JSON-LD. De bestaande publicatie- en creditflow is tijdens tests meegecontroleerd.

## Canonical-, redirect- en sitemapcontrole

Alle live controles vonden vóór de release van deze branch plaats.

| URL of patroon | Live bewijs | Beleid na release |
| --- | --- | --- |
| `/`, `/?zoek=sales` | Beide 200 en homepagecanonical, beide index/follow. | Schone homepage blijft indexeerbaar. Gefilterde resultaten en homepage-resultaatpaginering blijven bruikbaar met noindex, follow. |
| `/vacatures`, `?page=2`, `?page=1&utm_source=test` | 200, schone canonical voor pagina 1 en zelfcanonical voor pagina 2. | Geldige pagina 2+ alleen met `?page=N` in de canonical. Pagina's voorbij het einde geven 404. |
| Vacaturefilters, sortering en gecombineerde query | Combinatie van plaats, dienstverband, vergoeding en sortering gaf 200, noindex/follow en `/vacatures` als canonical. | Bestaande regels behouden. Typetaxonomie blijft op het eigen schone archief. Lege vacaturetaxonomieën blijven 200 met noindex, follow en zonder sitemapvermelding. |
| `/bedrijven`, `?page=2`, `?q=Acme&page=2` | 200. De gefilterde variant wees naar de onjuiste onbewerkte pagina 2 en was indexeerbaar. | Filter naar schoon overzicht met noindex, follow. Geldige onbewerkte paginering blijft zelfcanoniek. |
| Bedrijfsdetail `/bedrijven/salesenmarketingvacaturesnl` | 200, één eigen canonical, index/follow en één Organization. | Publieke bedrijfsprofielen behouden hun canonical. |
| Actuele vacaturedetails | HEAD 200 voor `export-inside-sales-representative`, `commercieel-medewerker-bbl` en `commercieel-medewerker-binnendienst`. | Canonical- en schema-inhoud via repositorytests. Ontbrekende metadata geeft geen JobPosting-blok. |
| `/blog`, `/blog?page=2`, `/blog/categorie/carriere`, `/blog/tag/adviserend-verkopen` | 200 en zelfcanonical. De live `?page=2`-varianten van de steekproef declareerden de eigen paginacanonical. | Geldige categorie- en tagpaginering blijft zelfcanoniek. Een pagina buiten het daadwerkelijke aantal pagina's geeft 404. |
| WordPress-blogs uit SMV-045 en aanvullingen | 301 op de gecontroleerde bronnen. Bestemmingen gaven 200, ook `/blog/opvallen-bij-je-sollicitatie` en `/blog/waarom-churn-nooit-zomaar-ontstaat` bij hercontrole. | Exacte mappings en querybehoud. De blogdetailpagina `/blog/beste-verkoper-praten-of-luisteren` had live één BlogPosting en eigen canonical. |
| Oude vacatures | De gecontroleerde bronregels gaven de bedoelde 301. HCS geeft bewust 404 wegens vervulling. Een onbekende oude vacature-URL gaf 404. | Behoud de exacte HCS-bestemming. Een directe 410 is optioneel vervolgwerk. |
| Slashvariant `/vacatures/` | Eén 301 naar `/vacatures` op www. | Bestaand padgedrag en trackingparameters behouden. |
| HTTPS non-www | Dubbele 200 zoals hierboven, inclusief dubbele sitemap. | 301 naar het corresponderende HTTPS-www-pad. |
| HTTP | www schakelde direct naar HTTPS-www. Non-www schakelde eerst naar HTTPS non-www. | Laat Hostinger HTTP rechtstreeks naar HTTPS-www sturen als de edge het verzoek opvangt. Controleer op extra hop voor HTTP non-www en historische paden. |
| `prelive` | HEAD op `/` en `/vacatures` en GET op `/robots.txt` gaven 404. | Bescherm eventuele opnieuw geactiveerde staging met de bestaande hostingbeveiliging, non-production robots en HTML-noindex. |

Op www bevatte de sitemap 160 unieke absolute HTTPS-www-URL's, 151 `lastmod`-waarden en geen query-, admin- of prelive-URL. De homepage wordt als origin zonder expliciete slash geserialiseerd. HTTP gebruikt voor die origin hetzelfde rootpad. De URL's in de steekproef sloten aan bij hun canonicals, met de non-www-sitemap als uitzondering. `lastmod` van archieven is verwijderd omdat de taxonomie-update geen betrouwbare datum voor wisselende archiefinhoud is. De sitemap behoudt `updated_at` voor vacature-, bedrijf- en blogdetails. Dat is een recorddatum. Relatie- of themaveranderingen hoeven die datum niet te wijzigen. [Google-richtlijnen voor sitemaps](https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap).

Live `robots.txt` stond crawlen toe, sloot `/dashboard` uit en verwees naar de www-sitemap. De succesvolle HTML-steekproef had geen `X-Robots-Tag`. Testdekking bevestigt dat staging de algemene crawlblokkade en HTML `noindex, nofollow` toepast. De applicatieauthenticatie blijft de beveiliging van besloten routes.

## Overige schema's

De homepage en vacatureoverzichten hadden in de live steekproef geen JSON-LD. Blog-, tag- en vacaturearchieven krijgen geen schema van individuele artikelen of vacatures. Homepage-Organization, BreadcrumbList en eventuele overzichtsmarkup zijn hier niet toegevoegd. BlogPosting gebruikt headline, inhoud, pagina-URL, relevante datums en waar aanwezig afbeelding, categorie en tags. Gecontroleerde blog- en bedrijfsdetails hadden ieder één hoofdobject. Er waren geen dubbele JSON-LD-identifiers in de steekproef. Identifiers, auteur/publisher en breadcrumbs kunnen gericht worden toegevoegd wanneer de gegevens en het gebruik daar aanleiding toe geven.

## Open redactionele controle en migratierisico's

1. Draai `php artisan seo:audit-vacancies` op een geautoriseerde omgeving met leesrechten. Gebruik bij voorkeur een actuele read-only export om het effect vóór deployment te meten. Controleer bronbewijs voor gegevens die je aanvult of mapt.
2. Vul bij handmatige en legacy-vacatures de werkelijke werkplaats en het werkland in wanneer de locatie onduidelijk is. Controleer VNOM- en Orange Career-mappings op de werkstandplaats en landcode. Geef feeds alleen een dienstverband via bevestigde aliases. Oude Orange Career-salarissen en OTE vragen bronvergelijking vóór gebruik als basissalaris.
3. De HCS-404 wegens vervulling is geaccepteerd. De bredere SMV-044-inventaris en volledige SMV-046-crawl blijven afhankelijk van WordPress-, GSC- en verkeersdata. De overige historische URL's zijn niet uitputtend gecrawld.
4. De striktere toelatingsvoorwaarden kunnen het aantal JobPosting-items in GSC verlagen wanneer er onvoldoende betrouwbare gegevens zijn. Controleer dit per bron vóór brede validatie. Een geldige webpagina kan tegelijk ongeschikt zijn voor Google Jobs.
5. Live vacaturedetails zijn hoofdzakelijk via HEAD gecontroleerd, omdat GET een detailweergave registreert. De oorspronkelijke bestaande smoketest had al enkele publieke GET-controles uitgevoerd voor de 404-stop. De gewijzigde smoketest gebruikt HEAD voor bestemmingen. De productie-JSON-LD en het resultaat van de Rich Results Test zijn nog te bevestigen met goedgekeurde representatieve voorbeelden.

## Gewijzigde bestanden

- Schema en data-audit: `app/Support/Seo/{StructuredData,EmploymentType,JobPostingLocation}.php`, `app/Console/Commands/AuditVacancySeo.php`, `config/seo.php`.
- Details en sollicitatiebestemming: `app/Models/Vacancy.php`, `app/Http/Controllers/{VacancyController,OutboundApplyController}.php`, `resources/views/vacancies/show.blade.php`.
- Zoekmetadata en sitemap: `app/Http/Controllers/{BlogPostController,CompanyController,SeoController}.php`, `resources/views/home.blade.php`, `resources/views/companies/index.blade.php`.
- Redactionele invoer: `app/Filament/Resources/Vacancies/Schemas/VacancyForm.php`.
- Host en migratiesmoke: `public/.htaccess`, `tests/Smoke/legacy_redirects.py`, `docs/data/redirects.csv`.
- Regressies: `tests/Feature/{SeoFoundation,Blog,CompensationContract,ImportCompensationNormalization,JoobsPersistence,PublicCompanyIndex,SelectedLegacyVacancyMigration,VacancyDescription,VnomProductionConfiguration}Test.php`.
- Documentatie: `docs/SEO.md` en dit reviewdocument.

## Testresultaten

| Controle | Resultaat |
| --- | --- |
| `php8.3 artisan test --compact` | 1.120 geslaagd, 7.630 assertions. De suite gebruikt een lokale SQLite-testdatabase in het geheugen. |
| `php8.3 artisan route:list --except-vendor` | 119 routes. |
| Lokale Apache 2.4.58 met de aangepaste `.htaccess` | 489 geslaagd. De bestaande redirect-CSV, querybehoud, slashvarianten, www, non-www, staginghost en 308 voor een schrijfmethodetest zijn met een lokale HTTP-fixture gecontroleerd. De Hostinger-edge valt buiten deze test. |
| Bestaande productie-redirectsmoke | 364 geslaagd op HTTPS-www met de bewuste HCS-404. De nieuwe non-www-regels zijn lokaal getest en staan nog niet op productie. |
| Pint en `git diff --check` | De aangepaste PHP-bestanden zijn schoon op de vijf bestaande Pint-regels in `VacancyForm.php` na. Een apart bestand van de versie op `HEAD` gaf dezelfde vijf afwijkingen. Buiten dat bestand slaagde Pint. `git diff --check` slaagde. |
| Browser, Vite en rich results | Geen CSS/JS- of assetwijzigingen. Metadata, HTML en JSON-LD zijn via HTTP-featuretests gecontroleerd. De Google-validatie van productievoorbeelden staat open. |

## Deployment en Search Console

1. Na review en merge controleert de beheerder de schone productiewerkboom en beoogde commit op Hostinger in de bestaande Laravel-root `/home/u478168778/domains/salesenmarketingvacatures.nl/smv`. Haal de goedgekeurde release op met `git pull --ff-only origin main` en vernieuw Laravel-caches met `php artisan optimize:clear` en `php artisan optimize` onder PHP 8.3. Verifieer eerst de bestaande productieconfiguratie voor `APP_ENV` en `APP_URL`. Voor SMV-131 zijn geen migraties of Vite-rsync nodig.
2. **Werk de actieve Hostinger-ingang `public_html/.htaccess` apart bij.** De Git-update onder `smv/` werkt alleen `smv/public/.htaccess` bij. Zo is de gescheiden webroot ook gedocumenteerd bij de vorige release. De read-only SSH-controle van beide paden strandde op `Permission denied (publickey,password)`. Bevestig daarom vóór release via hPanel of geautoriseerde SSH de actieve documentroot en dat `public_html/.htaccess` een afzonderlijk bestand is. Neem daarin alleen de geteste herschrijfregels over en behoud de bestaande PHP-entrypoint, beveiliging en lokale hostregels. Controleer ook de HTTP-omleiding op de edge.
3. Herhaal `python3 tests/Smoke/legacy_redirects.py https://www.salesenmarketingvacatures.nl --alias https://salesenmarketingvacatures.nl`. Controleer de HCS-uitkomst afzonderlijk en herhaal robots, sitemap, homepage, vacaturefilters, geldige blogpaginering en 404 voor overloop. Controleer de eerste respons van HTTP/non-www en het aantal hops vanaf de historische routes. Bij een afwijkende canonical of responsconfiguratie herstel je de vorige release en de vorige actieve rewriteconfiguratie.
4. Exporteer vóór validatie uit **Vacatures / Job postings** de voorbeeld-URL's voor `Missing field employmentType`, het aantal en de datum van het rapport. Exporteer uit **Pagina-indexering** de voorbeelden voor `Alternate page with proper canonical tag`, inclusief laatste crawldatum waar beschikbaar. Neem bij verschillen ook de voorbeelden uit de melding voor een andere door Google gekozen canonical op. In deze sessie was geen geautoriseerde Search Console-property beschikbaar.
5. Open **URL-inspectie** voor een gewijzigde vacature per bron, een gewone canonical, een bewuste filtervariant, een legacybron en de non-www-variant. Noteer uit het geïndexeerde resultaat de laatst gecrawlde datum, de URL die SMV declareert en de door Google gekozen canonical. Gebruik **Live URL testen** om het na deployment opgehaalde HTML-resultaat en de indexeringsvoorwaarden te verifiëren. De live test stelt Googles gekozen canonical niet vast.
6. Gebruik de [Rich Results Test](https://search.google.com/test/rich-results) voor ten minste een actuele geverifieerde handmatige vacature, een gecorrigeerde feedvacature en een legacyvacature met volledige gegevens. Controleer beschrijving, land, dienstverbanden, salarisperiode en deadline tegen de zichtbare inhoud. Test een gesloten of verlopen URL op afwezigheid van JobPosting. Vraag vervolgens indexering aan voor een kleine selectie belangrijke, herstelde canonieke 200-URL's. Gebruik **Oplossing valideren** voor het dienstverbandprobleem zodra de gecorrigeerde voorbeelden verifieerbaar zijn. Geef bewust alternatieve URLs de tijd om opnieuw te worden gecrawld. [URL-inspectie](https://support.google.com/webmasters/answer/9012289) · [Pagina-indexering](https://support.google.com/webmasters/answer/7440203).
7. Dien alleen de HTTPS-www-sitemap in. Controleer daarna crawlresultaten, uitgesloten vacature-items, 404/redirectmeldingen, gekozen canonicals en organisch verkeer voor de belangrijkste oude landingspagina's. Vergelijk crawldatums met de omschakeldatum voordat je een WordPress-waarneming als Laravel-regressie registreert.
