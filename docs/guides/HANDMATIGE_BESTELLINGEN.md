# Handmatige bestellingen — gebruikershandleiding

Voor Sales / Editor, Operations en Admin (beheerder). Deze handleiding beschrijft het handmatig verwerken van een commerciële bestelling, vanaf het akkoord met de werkgever tot het publiceren van een vacature en het registreren van de externe betaling. De screenshots komen uit de lokale demo-omgeving; de getoonde bedragen en gegevens zijn voorbeelden.

## 1. Wie doet wat?

| Rol | Verantwoordelijkheid |
| --- | --- |
| Sales / Editor | Bestelling aanmaken voor een werkgever, vacature voorbereiden, vrijgegeven bedrijfscredit koppelen en vacature publiceren. |
| Admin | Bestelling beoordelen, externe factuur registreren, credits vrijgeven en ontvangen externe betaling registreren. |
| Operations | Notificatie over vrijgegeven credits ontvangen en de operationele opvolging verzorgen, voor zover de gebruiker over de benodigde rechten beschikt. |

**Belangrijk:** de externe factuur, de vrijgave van credits, de betaling en de publicatie zijn afzonderlijke stappen. Een factuur registreren in SMV is niet hetzelfde als een factuur maken of versturen. Een vrijgegeven credit maakt publicatie mogelijk nadat deze aan een geschikte vacature is gekoppeld. De betaling mag dan nog openstaan. Een conceptvacature kan al vóór creditvrijgave worden voorbereid.

## 2. Flow in één oogopslag

```mermaid
flowchart TD
    A[Sales: bestelling aanmaken] --> B[Notificatie aan Admin]
    B --> C[Admin: externe factuur registreren]
    C --> D[Admin: credits vrijgeven]
    D --> E[Notificatie aan Editor / Operations]
    E --> F[Sales: vacature als concept opslaan of openen]
    F --> G[Sales: bedrijfscredit koppelen]
    G --> H[Sales: vacature controleren en publiceren]
    C --> I[Admin: betaling opvolgen]
    I --> J[Admin: ontvangen betaling registreren]
```

In dit voorbeeld bestellen we voor Mode Tuin CV twee standaardpakketten van € 189,00 excl. btw per pakket, elk met één credit en een plaatsingsduur van 60 dagen. Het totaal is € 378,00 excl. btw en € 457,38 incl. 21% btw. Gebruik bij een echte bestelling altijd de afgesproken gegevens.

## 3. Sales / Editor — bestelling aanmaken

### Stap 1 — Open het overzicht

Ga in het dashboard naar **Commercieel → Handmatige Bestellingen**. In het voorbeeld staat het overzicht op **Mijn verkooporders**. Klik op **Nieuwe handmatige bestelling**.

![Editor 1 — Overzicht van handmatige bestellingen](images/manual-placements/editor-1-overview.png)

### Stap 2 — Vul de bestelgegevens in

Selecteer de bestaande bevoegde werkgever, het bedrijf en het gewenste pakket. Vul het aantal pakketten in en voeg zo nodig een interne commerciële notitie toe met de gemaakte afspraak. Het aantal bestelde credits volgt uit het aantal pakketten maal het aantal credits per pakket. Controleer de invoer en klik op **Aanmaken**.

![Editor 2 — Nieuwe handmatige bestelling aanmaken](images/manual-placements/editor-2-handmatige-bestelling-aanmaken.png)

### Stap 3 — Controleer de aangemaakte bestelling

De bestelling krijgt een eigen SMV-referentie. De melding **Handmatige bestelling aangemaakt** verschijnt. De status is **Factuur registreren**, de factuur is nog niet geregistreerd en de credits zijn nog niet vrijgegeven. Een conceptvacature voorbereiden is al mogelijk.

![Editor 3 — Bestelling aangevraagd](images/manual-placements/editor-3-handmatige-bestelling-aangevraagd.png)

### Stap 4 — Controleer de verkooporders

Ga terug naar het overzicht. De nieuwe bestelling staat tussen de eigen verkooporders, met de huidige status.

![Editor 4 — Overzicht na aanvraag](images/manual-placements/editor-4-overzicht-handmatige-bestellingen-na-aanvraag.png)

**Overdracht aan Admin:** bij het aanmaken van de bestelling wordt een notificatie naar Admin gestuurd. In deze demonstratie laten we deze overdracht na stap 4 zien. Admin registreert de externe factuur en geeft vervolgens de credits vrij. Sales kan ondertussen desgewenst alvast een conceptvacature maken.

## 4. Admin — factuur registreren en credits vrijgeven

### Stap 5 — Open de te behandelen bestellingen

Ga naar **Commercieel → Handmatige Bestellingen**. Het getoonde overzicht **Te behandelen door beheerder** helpt om bestellingen te vinden waarvoor administratieve opvolging nodig is. Open de juiste bestelling aan de hand van de referentie en het bedrijf.

![Admin 1 — Overzicht voor de beheerder](images/manual-placements/admin-1-handmatige-bestellingen-overview.png)

### Stap 6 — Bekijk de status en controleer de gegevens

Controleer de bestelling, het bedrag en de pakket-/creditgegevens. Bij een nieuwe bestelling is de eerstvolgende stap **Factuur registreren**. De administratieve acties zijn zichtbaar voor Admin; creditvrijgave is op dit moment nog niet beschikbaar.

![Admin 2 — Bestelling wacht op factuurregistratie](images/manual-placements/admin-2-bestelling-status.png)

### Stap 7 — Registreer de externe factuur

Maak en verstuur de factuur via de externe facturatieprocedure. Klik in SMV op **Factuur registreren** en vul de **Externe factuurreferentie**, **Factuurdatum** en **Vervaldatum** in. Controleer de gegevens en klik op **Bevestigen**.

![Admin 3 — Externe factuur registreren](images/manual-placements/admin-3-factuur-registreren.png)

### Stap 8 — Controleer de factuurstatus

De factuurstatus verandert naar **Factuur geregistreerd** en de volgende stap is **Credits vrijgeven**. De externe betaling kan afzonderlijk worden geregistreerd. De credits zijn nog niet beschikbaar voor Sales.

![Admin 4 — Status na factuurregistratie](images/manual-placements/admin-4-status-na-factuur-registratie.png)

### Stap 9 — Geef de credits vrij

Klik op **Credits vrijgeven**. Het bevestigingsvenster vraagt om te bevestigen dat de externe factuur is aangemaakt en verzonden. Controleer dit voordat je op **Bevestigen** klikt. De betaling kan later apart worden geregistreerd.

![Admin 5 — Credits vrijgeven](images/manual-placements/admin-5-credits-vrijgeven.png)

**Overdracht aan Editor / Operations:** na de creditvrijgave wordt een notificatie naar Editor / Operations gestuurd. De vrijgegeven credits kunnen nu worden gebruikt om vacatures te plaatsen.

### Stap 10 — Controleer de vrijgave

De melding **Credits vrijgegeven** verschijnt. In het voorbeeld zijn twee credits beschikbaar. De drie statussen zijn nu **Betaling openstaand**, **Factuur geregistreerd** en **Credits vrijgegeven**. Admin hoeft niet eerst de betaling te registreren voordat Sales verder kan.

![Admin 6 — Status na creditvrijgave](images/manual-placements/admin-6-status-na-credit-vrijgave.png)

### Stap 11 — Gebruik filters voor administratieve opvolging

Open in het overzicht het filtermenu via het trechtericoon. De volgende filtervelden zijn zichtbaar:

| Filter | Gebruik |
| --- | --- |
| Overzicht | Selecteer een werkvoorraad, bijvoorbeeld **Betaling openstaand** om nog te ontvangen betalingen op te volgen, of **Te behandelen door beheerder** voor administratieve opvolging. |
| Status | Selecteer de gewenste bestelstatus, bijvoorbeeld **Factuur registreren**, **Credits vrijgeven** of **Betaling openstaand**. |
| Bedrijf | Beperk het overzicht tot een specifiek bedrijf. |
| Factuurstatus | Maak onderscheid tussen een niet-geregistreerde en een geregistreerde factuur. |
| Creditvrijgave | Maak onderscheid tussen bestellingen waarvan de credits nog niet of al wel zijn vrijgegeven. |

Klik op **Filters toepassen** om de selectie te gebruiken. Gebruik **Resetten** om de filters terug te zetten. De screenshot toont de filtervelden, niet alle beschikbare opties binnen elk keuzemenu.

![Admin 7 — Filters voor handmatige bestellingen](images/manual-placements/admin-7-handmatige-bestellingen-filter-overview.png)

## 5. Sales / Editor — vacature maken en publiceren

### Stap 12 — Controleer de bestelling na de notificatie

Open opnieuw **Handmatige Bestellingen**. Bij de betreffende bestelling staat nu **Credits vrijgegeven**. De betaling kan nog openstaan. In het voorbeeld zijn twee credits beschikbaar.

![Editor 5 — Overzicht na toewijzing van credits](images/manual-placements/editor-5-bestelling-overzicht-na-toewijzing-credits.png)

### Stap 13 — Open de bestelling

Controleer onder **Betaling en credits** hoeveel credits zijn besteld, toegekend, beschikbaar, gekoppeld en actief. Klik op **Nieuwe vacature maken** om vanuit de bestelling een vacature voor dit bedrijf voor te bereiden. Gebruik **Conceptvacatures bekijken** om een reeds voorbereide vacature terug te vinden.

![Editor 6 — Bestelling bekijken na creditvrijgave](images/manual-placements/editor-6-bestelling-bekijken.png)

### Stap 14 — Maak een conceptvacature

Het bedrijf is in het getoonde formulier al geselecteerd. Vul de functietitel, vacaturetekst, locatie, arbeidsvoorwaarden, categorieën en relevante sollicitatiegegevens in. Controleer de publicatiegegevens en sla de vacature op met status **Concept**. Een handmatige bestelling koppelt niet automatisch een credit aan de vacature; dat gebeurt in een aparte stap.

![Editor 7 — Vacature aanmaken vanuit bestelling](images/manual-placements/editor-7-vacature-aanmaken-vanuit-bestelling.png)

### Stap 15 — Open het opgeslagen concept

De vacature staat op **Concept**. Onder **Credits en publicatie** is zichtbaar dat er nog geen credit gekoppeld is. Klik op **Credit koppelen**.

![Editor 8 — Vacature opgeslagen als concept](images/manual-placements/editor-8-vacature-na-opslaan-concept.png)

### Stap 16 — Selecteer een beschikbaar credit

Selecteer een vrijgegeven credit van hetzelfde bedrijf. De lijst toont in het voorbeeld het pakket, de plaatsingsduur en de bijbehorende bestelreferentie. Kies het juiste credit en klik op **Bevestigen**.

![Editor 9 — Beschikbaar credit koppelen](images/manual-placements/editor-9-koppel-credit.png)

### Stap 17 — Controleer de koppeling

De melding **Credit gekoppeld** verschijnt. De vacature is nog steeds een concept, maar er is nu een credit gekoppeld waarmee deze kan worden gepubliceerd. Klik op **Bewerken** om verder te gaan.

![Editor 10 — Credit gekoppeld aan conceptvacature](images/manual-placements/editor-10-credit-gekoppeld.png)

### Stap 18 — Publiceer de vacature

Controleer de vacature inhoudelijk en kies onder **Credits en publicatie** de status **Publiceren**. Stel zo nodig een toekomstige publicatiedatum in; voor directe publicatie kan het veld **Publiceren op** leeg blijven volgens de getoonde veldinstructie. Sla de wijzigingen op. Controleer vervolgens of de vacature bij directe publicatie daadwerkelijk publiek zichtbaar is.

![Editor 11 — Vacature gereed voor publicatie](images/manual-placements/editor-11-vacature-publishbaar.png)

De laatste screenshot toont dat de vacature publiceerbaar is en dat de status op **Publiceren** kan worden gezet. De daadwerkelijke opslag en publieke weergave zijn niet in de aangeleverde screenshots vastgelegd.

Voor een tweede vacature herhaal je de concept-, creditkoppel- en publicatiestappen met een beschikbaar credit.

## 6. Admin — externe betaling opvolgen

De betaling staat los van creditvrijgave en publicatie. Gebruik het overzicht **Betaling openstaand** om de betreffende bestelling te vinden. Zodra de externe betaling daadwerkelijk is ontvangen, open je de bestelling en gebruik je **Betaling registreren**. Controleer de geregistreerde gegevens aan de hand van de externe betaling. Registreer geen betaling die nog niet ontvangen is.

De actie **Betaling registreren** is zichtbaar in de Admin-screenshots, maar het invoervenster en de status na betalingsregistratie zijn niet aangeleverd. Deze handleiding doet daarom geen uitspraken over de exacte velden, de uiteindelijke status of eventuele deelbetalingen. Annuleren is eveneens zichtbaar, maar valt buiten deze demonstratie.

## 7. Beknopt demoscript / handmatige acceptatiecheck

Gebruik een testbedrijf met een bevoegde werkgever, een beschikbaar pakket, een Sales/Editor-account en een Admin-account. Controleer de notificaties via de voor de testomgeving ingestelde ontvanger of het testkanaal; een bevestigingsmelding op het scherm is geen bewijs van e-mailbezorging.

- [ ] **Sales:** maak een bestelling voor twee standaardpakketten aan. Controleer de berekening, referentie en status **Factuur registreren**.
- [ ] **Overdracht:** controleer de notificatie aan Admin.
- [ ] **Admin:** open de bestelling en registreer de externe testfactuur. Controleer dat de factuur geregistreerd is, terwijl de credits nog niet zijn vrijgegeven.
- [ ] **Admin:** geef de credits vrij. Controleer dat twee credits beschikbaar zijn en dat de betaling nog openstaat.
- [ ] **Overdracht:** controleer de notificatie aan Editor / Operations.
- [ ] **Sales:** controleer de bestelling in het eigen overzicht. Maak een vacature als concept en controleer dat deze nog geen credit heeft.
- [ ] **Sales:** koppel een vrijgegeven credit van hetzelfde bedrijf. Controleer dat de vacature nog concept is maar nu publiceerbaar is; controleer ook dat het aantal beschikbare credits met één afneemt.
- [ ] **Sales:** publiceer de vacature en controleer bij directe publicatie de publieke vacaturepagina.
- [ ] **Admin:** filter op **Betaling openstaand** en controleer of de bestelling nog zichtbaar is. Registreer een externe testbetaling en controleer de status en creditgegevens.

De checklist beschrijft de uit te voeren controles; het is geen verslag van reeds geslaagde tests. De notificaties zijn opgenomen op basis van de aangeleverde procesnotities. De precieze bezorging, autorisatie, uiteindelijke publicatie en betalingsregistratie moeten tijdens een live demonstratie of acceptatietest worden gecontroleerd.
