# SMV-133 · Partnerattributie en vacature-engagement

## Audit vóór de wijziging

De schone lokale `main`, de lokale `origin/main` en GitHub wezen naar `595e990`, de merge van SMV-132. De VNOM-regressietest legt vast dat de bronmapping `application_mode=external` zet, `applyUrl` als bestemming opslaat en de publieke externe sollicitatieroute gebruikt. De audit gebruikte de repository en lokale testdata.

| Onderdeel | Bestaand gedrag |
|---|---|
| Vacaturedetail | Een daarvoor in aanmerking komende GET registreert een ruwe detailweergave. `vacancy_detail_views` bevat een rij-ID, vacature-ID en tijdstip. |
| Externe sollicitatie | `OutboundApplyController` controleert de sollicitatiemethode, vacature, publieke zichtbaarheid van het bedrijf en de opgeslagen HTTP(S)-URL. `OutboundApplyClick` bewaart een rij-ID, vacature-ID en kliktijdstip. Bedrijf en importbron volgen uit de vacature. De bestemming ging ongewijzigd in de redirect. |
| E-mailsollicitatie | De drie sollicitatieknoppen op het vacaturedetail hadden een rechtstreeks `mailto:`-adres. |
| Interne sollicitatie | Alle drie de knoppen linken naar het interne formulier. `ApplicationController` slaat een gevalideerde inzending op in `applications` en maakt notificatie-intenties aan. |
| Rapportage | `OutboundApplyClickReport`, `OutboundApplyClickFilters` en de Filament-pagina bieden periode-, vacature-, bedrijfs- en bronfilters. De periode loopt van begindag tot en met einddag in UTC. `OutboundApplyClickCsv` exporteert aggregaten per vacature. Externe ruwe CTR is klikken gedeeld door detailweergaven maal 100. Bij nul weergaven is de CTR onbeschikbaar. Herhaalde verzoeken en bots kunnen de CTR boven 100% brengen. |
| Bewaring | `OutboundApplyClickPruner` verwijdert kliks met een tijdstip strikt vóór de UTC-grens van 24 kalendermaanden. Het bestaande commando draait om 02:30 UTC in batches van 1.000. Detailweergaven hebben hun eigen dagelijkse pruning om 02:35 UTC met dezelfde termijn. Bij definitieve verwijdering van een vacature verwijderen de foreign keys de bijbehorende eventrijen. |

Alle drie externe knoppen gebruikten al `vacancies.apply.external`. Bedrijfscontactlinks via e-mail staan los van de sollicitatieknoppen. De importmapping bewaart het querygedeelte en fragment van de aangeleverde sollicitatielink. VNOM gebruikt een directe mapping van `applyUrl`. Een bestaande Joobs-regressie bevestigt behoud van feed-UTM’s. De Orange Career-fixture bevat zowel openbare sollicitatielinks als een 8vance-authenticatieflow.

## Externe attributie

`ExternalApplicationUrlBuilder` stelt de redirect samen nadat de vacature en het bedrijf als publiek zijn gecontroleerd. De enige bestemming komt uit de opgeslagen vacature-URL. De bestaande validatie vereist een absolute HTTP(S)-URL met een host en zonder gebruikersnaam of wachtwoord. Bezoekersparameters kunnen de bestemming, campagne of ontvanger niet bepalen. De database-URL behoudt de oorspronkelijke waarde.

De builder leest de bestaande querysleutels en voegt uitsluitend ontbrekende UTM’s toe vóór het fragment. Volgorde, dubbele querysleutels, lege waarden, procentcodering, partner-UTM’s en bestaande klik-ID’s blijven behouden. De sleutelcontrole herkent ook percent-gecodeerde namen. Bij bekende kenmerken van ondertekende, authenticatie- of token-URL’s gaat de oorspronkelijke URL in de redirect. Voor partners met eigen ondertekeningsvelden of andere URL-beperkingen kan de bronbeheerder alle verrijking uitschakelen. De externe klik blijft meetellen bij beide vormen van URL-behoud.

### Configuratie per importbron

Open **Importbronnen → Bewerken → Geavanceerde broninstellingen → Configuratie (JSON)** en voeg `application_attribution` toe aan het bestaande JSON-object. Laat de overige instellingen staan.

```json
{
  "application_attribution": {
    "enabled": true,
    "preserve_url": false,
    "utm_source": "salesenmarketingvacatures",
    "utm_medium": "jobboard",
    "utm_campaign": "orange-career",
    "include_vacancy_id": false
  }
}
```

| Sleutel | Standaard en effect |
|---|---|
| `enabled` | `true`. Met `false` blijft de uitgaande URL intact. |
| `preserve_url` | `false`. Met `true` blijft de volledige link byte voor byte intact, ook als `enabled` op `true` staat. |
| `utm_source` | `salesenmarketingvacatures`. |
| `utm_medium` | `jobboard`. |
| `utm_campaign` | De stabiele importbronslug, bijvoorbeeld `vnom`. Een handmatige vacature zonder importbron krijgt `handmatig`. |
| `include_vacancy_id` | `false`. Met `true` wordt ontbrekende `utm_content` gevuld met bijvoorbeeld `smv-123`. |

Campagnewaarden ondersteunen maximaal 80 letters, cijfers, koppeltekens en underscores en beginnen met een letter of cijfer. Gebruik vaste, niet-persoonlijke labels. Ongeldige UTM-waarden vallen terug op de standaard. Een afwijkend partnerformaat kan via de oorspronkelijke URL uit de feed worden aangeleverd. Gebruik `preserve_url` als er geen aanvullende parameters mogen worden meegestuurd.

### Voorbeeldlinks

VNOM-voorbeeld op basis van het pad in de testfixture.

```text
https://www.vnom.nl/voorbeeldvacature/sollicitatie-start/?utm_source=salesenmarketingvacatures&utm_medium=jobboard&utm_campaign=vnom
```

Illustratieve openbare Orange Career-link met een bestaande klik-ID en partner-UTM. Alleen de ontbrekende medium- en campagneparameters komen erbij.

```text
https://www.orangecareer.nl/?vacancyId=12345&directApply=1&click_id=voorbeeld&utm_source=orange-feed&utm_medium=jobboard&utm_campaign=orange-career
```

Een 8vance-link met `authState=register` behoudt zijn oorspronkelijke query. Dit geldt ook als de bron een campagne heeft ingesteld. Voor een afwijkende authenticatieflow met eigen veldnamen zet de bronbeheerder `preserve_url` aan.

## E-mailklik en interne sollicitatie

Alle drie e-mailknoppen openen `/vacatures/{vacancy}/solliciteren/email`. De route controleert de zichtbaarheid van vacature en bedrijf, de e-mailmodus en het opgeslagen e-mailadres. Een geldige GET telt eenmaal als `email_click`. Een HEAD-verzoek schrijft geen klik. De tussenpagina heeft een gewone `mailto:`-link en toont het adres voor bezoekers zonder ingestelde e-mailclient. Het onderwerp gebruikt de vacaturetitel en een vaste SMV-referentie, bijvoorbeeld `Sollicitatie: Accountmanager (SMV-123)`. Ontvanger en onderwerp worden voor de URI gecodeerd. De link veroorzaakt geen tweede verzoek aan SMV. [RFC 6068 over mailto-links](https://datatracker.ietf.org/doc/html/rfc6068).

De e-mailklik meet het openen van de e-mailstap. Op de tussenpagina klikt de bezoeker vervolgens op **Open e-mailprogramma** of kopieert het adres. SMV kan niet vaststellen of de e-mailclient is geopend of het bericht is verstuurd. De bestaande interne procedure telt ingediende formulieren via `applications.created_at`. Verwijderde sollicitatierecords tellen niet mee.

## Filament en CSV

**Rapportage → Vacature-engagement** blijft toegankelijk voor `admin` en `super-admin`. De bestaande filters gelden voor het rapport en de CSV.

- Het overzicht en de vacaturetabel tonen detailweergaven, externe sollicitatieklikken, e-mailklikken, interne sollicitaties, externe CTR, e-mail-CTR en ruwe sollicitatie-intentie.
- Beide CTR’s delen de klikken van hun eigen type door de ruwe detailweergaven. De UI gebruikt `N/B` en de CSV `N/A` bij nul weergaven.
- Sollicitatie-intentie is de som van externe en e-mailklikken. Eén bezoeker kan meerdere ruwe interacties opleveren.
- De partnersamenvatting toont weergaven, externe klikken, e-mailklikken, externe ruwe CTR en de huidige ingestelde of afgeleide UTM-campagne. De getoonde campagne bewijst niet welke UTM’s een specifieke klik heeft meegestuurd. Feedwaarden en URL-behoud kunnen voorgaan. De bron- en bedrijfstoewijzing volgt de actuele vacaturekoppeling.
- De CSV behoudt de oorspronkelijke externe kolommen en voegt `raw_email_apply_clicks`, `raw_email_apply_ctr_percent`, `internal_applications`, `raw_apply_intent_clicks` en `configured_utm_campaign` toe.

Illustratief voorbeeld voor VNOM over een periode van 30 dagen met 180 vacatureweergaven, 24 externe doorkliks en een ruwe externe CTR van 13,33%.

## Datamodel, privacy en bewaring

De additieve migratie `2026_12_23_120000_add_event_type_to_outbound_apply_clicks.php` voegt `event_type VARCHAR(20) NOT NULL DEFAULT 'external_click'` toe. Bestaande rijen behouden hun historische betekenis, ook als een vacature later van sollicitatiemethode wisselt. Nieuwe rijen krijgen expliciet `external_click` of `email_click`. De migratie bevat geen backfill en wijzigt geen historische migratie. De bestaande tijd- en vacature-indexen blijven in gebruik.

Klik-events bewaren alleen het type, tijdstip en de vacature-ID naast het rij-ID. Ze bewaren geen IP-adressen, user agents, e-mailadressen, volledige bestemmingslinks of trackingtokens. Er zijn geen trackingcookies toegevoegd. De standaard opslag van interne sollicitaties blijft in `applications`. Beide kliktypen vallen onder de bestaande 24-maandenpruning. Oude rapportperioden kunnen nog interne sollicitaties bevatten als die records volgens het aparte sollicitatiebeleid bewaard zijn.

In de Laravel-repository is geen publieke privacyverklaring gevonden die in deze wijziging kon worden bijgewerkt. Controleer vóór release de daadwerkelijk gepubliceerde verklaring en vul haar aan als ze de ruwe vacatureweergaven, e-mailstarts, uitgaande meting en bewaartermijn nog niet beschrijft. Vermeld bij partnerlinks dat de kandidaat naar een externe bestemming gaat en dat de partner zijn eigen meting beheert.

## Gewijzigde bestanden

- Routes en sollicitatiestappen in `routes/web.php`, `OutboundApplyController.php`, `EmailApplyController.php`, `resources/views/vacancies/show.blade.php` en `resources/views/applications/email.blade.php`.
- Attributie in `ExternalApplicationUrlBuilder.php` en helptekst bij de bestaande bronconfiguratie in `ImportSourceForm.php`.
- Eventtype en bestemmingsvalidatie in `ApplyClickType.php`, `OutboundApplyClick.php`, `Vacancy.php` en de additieve migratie.
- Rapportage en export in `OutboundApplyClickReport.php`, `OutboundApplyClickCsv.php`, `OutboundApplyClickReporting.php` en `resources/views/filament/pages/outbound-apply-click-reporting.blade.php`. Filters en pruning bleven functioneel hetzelfde.
- Regressies in `OutboundApplyClickTest.php`, `OutboundApplyClickRetentionTest.php`, `OutboundApplyClickReportingTest.php`, `ApplicationFlowTest.php`, `ApplicationMailTest.php`, `ImportSourceTest.php`, `PublicVacancyShowTest.php` en `VnomProductionConfigurationTest.php`.

## Releasecontrole na review

1. Controleer op staging de additieve migratie tegen de daar gebruikte MariaDB-versie en het volume van de kliktabel. Leg voor productie vooraf een herstelpunt vast. Pas bij deployment de migratie toe vóór het verkeer de nieuwe code bereikt. Laat de imports, URL-velden en bestaande bronmapping intact.
2. Leg met de partner vast welke links vrije queryparameters accepteren. Controleer voor een expliciete broninstelling de bestaande geavanceerde JSON en behoud overige sleutels. Voor VNOM volstaat bronslug `vnom` waar de link UTM’s accepteert.
3. Inspecteer na release de eerste `Location`-header op een goedgekeurde publieke vacature. Gebruik HEAD om de bestemming te valideren zonder klikevent. Volg de redirect hierbij niet.

   ```bash
   curl --silent --show-error --head 'https://salesenmarketingvacatures.nl/vacatures/<vacature-slug>/solliciteren/extern'
   ```

   Controleer status 302, de bedoelde host en het behoud van de oorspronkelijke query en het fragment. Test een gewone VNOM-link, een link met bestaande partner-UTM’s en een link die intact moet blijven. Deel bij de review geen volledige headers met gevoelige waarden.
4. Doe op staging of tijdens een afgesproken productiesmoke één normale GET per geteste sollicitatieroute en controleer per vacature de toename van het juiste type in Filament. Controleer de e-mailstap in een browser met een ingestelde e-mailclient. Laat de partner bij een afgesproken testdoorklik bevestigen dat de UTM’s de landingspagina en analytics bereiken.
5. Als applicatiecode moet worden teruggezet, behoud eerst de additieve kolom. Laat het oude rapport pas weer gebruiken nadat is beoordeeld hoe het met inmiddels opgeslagen e-mailrijen omgaat. Het verwijderen van de kolom na de livegang zou het onderscheid tussen beide eventtypen wissen.

## Grenzen van partnerattributie

De ontvangende partij kan UTM-verkeer meten als ze analytics gebruikt en haar redirects de parameters behouden. Bestaande klik-ID’s kunnen volgens het beleid van de partner voorrang krijgen. Rapportage in SMV toont uitgaande interacties, terwijl bevestiging van een voltooide sollicitatie een terugkoppeling van de partner vereist. Bron-specifieke ondertekening onder eigen parameternamen vraagt een partnerafspraak en waar nodig `preserve_url`. [Google Analytics over handmatige campagnetagging](https://support.google.com/analytics/answer/11242870).

## Verificatie

De lokale baseline op `595e990` slaagde met 70 tests en 362 assertions voor sollicitaties, vacaturedetailweergaven, klikregistratie, rapportage, bewaring en de VNOM-bronmapping.

- Volledige Pest-suite na implementatie met 1.147 geslaagde tests en 7.798 assertions. De gerichte herhaling na de laatste extra testasserties voor HEAD en het opslaan van bronconfiguratie slaagde met 131 tests en 811 assertions.
- Pint slaagde voor alle gewijzigde en nieuwe PHP-bestanden. `git diff --check` slaagde. De routelijst toont de externe en e-mailroute naast de drie interne sollicitatieroutes.
- De tests draaien met SQLite in het geheugen. Uitvoering van de migratie op MariaDB, een echte e-mailclient en de ontvangst van UTM’s door partneranalytics zijn releasecontroles.
- Voor deze review is geen aparte database gemigreerd en is geen import of deployment op productie uitgevoerd. De wijziging bevat Blade-templates en gebruikt bestaande frontendassets. Een frontendbuild is daarom overgeslagen.
