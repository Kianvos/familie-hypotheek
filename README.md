# Familiehypotheek

Nederlandstalig hypotheekportaal met Laravel 13, Vue 3 en TypeScript. De administratie staat in een relationele database. Bedragen worden in eurocenten bewaard en jaarrentes in basispunten.

## Lokaal gebruiken

Gebruik PHP 8.4 met PDO SQLite, Composer en Node.js 22. De meegeleverde .nvmrc kiest Node 22 bij gebruik van nvm.

Voor de al ingerichte projectmap start je de website met één opdracht.

```sh
npm start
```

Open [Familiehypotheek](http://127.0.0.1:8176) en laat de terminal open. Stop de server met Ctrl+C. Bij wijzigingen aan de frontend voer je eerst `npm run build` uit. Nieuwe databasemigraties pas je toe met `php artisan migrate`. Behoud de bestaande .env en APP_KEY.

Gebruik de volgende stappen alleen voor een nieuwe installatie in een lege omgeving.

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
npm ci
npm run build
npm start
```

Voor ontwikkeling kun je in een tweede terminal `npm run dev` starten.

Bezoekers krijgen een korte startpagina met **Inloggen** en **Account aanmaken**. Met `DEMO_ENABLED=true` verschijnt ook **Demo bekijken**. Pas na een klik maakt Familiehypotheek fictieve gegevens voor die sessie aan. Kies **Demo afsluiten** om terug te gaan. Een eigen account begint met een lege administratie.

## Samen gebruiken

1. Kies bij registratie **Leningnemer** of **Geldgever**. Je wisselt van overzicht via je profiel. Een account kan voor verschillende leningen verschillende rollen hebben.
2. Voeg een familiehypotheek toe met de namen van beide partijen. Na het opslaan kun je de andere partij uitnodigen. Via **Hypotheken → lening → Toegang** maak je later een nieuwe link of trek je de toegang in. Deel de link zelf via een privékanaal. De ontvanger en diens partner krijgen alleen deze lening te zien.
3. Kies **Instellingen → Mijn partner** om één partner aan je account te koppelen. Na acceptatie zien beide accounts elkaars bestaande en toekomstige leningen, inclusief bankhypotheken. Ontkoppelen trekt de afgeleide toegang weer in. De contractnamen blijven intact. Controleer die namen apart onder **Afspraken bewerken**.
4. Links verlopen na zeven dagen en werken één keer. Een vervangende link maakt de vorige ongeldig. Een link naar 127.0.0.1 werkt alleen op dezelfde computer. Gebruik een apart browserprofiel om de andere partij lokaal te testen.

## Betalingen en jaarcijfers

- Kies dag 1 en **Vorige maand** voor een betaling op 1 mei over april. Bij korte maanden wordt de laatste dag gebruikt. Een nieuwe lening met automatische registratie vult ook de verstreken termijnen in. Bij later inschakelen kies je of de eerdere termijnen ingehaald moeten worden.
- **Betalingen → Maandoverzicht** toont per leningdeel en jaar de termijnmaand, vervaldag, bedragen en actuele status. Open een maand om een betaling of schenking in te voeren of te controleren. Onder **Transacties** vind je losse boekingen en de controle van meerdere termijnen tegelijk.
- De server werkt verschuldigde termijnen bij zodra iemand de administratie opent. Er is geen permanente worker, cronjob of bankkoppeling nodig. De app voert geen bankoverschrijvingen uit.
- Een termijn kan per lening één keer worden geregistreerd. Open de transactie en kies **Datum of bedrag aanpassen** om een boeking te corrigeren. Controleer automatisch geregistreerde bedragen tegen de afschriften. De jaaropgave telt alleen bevestigde betalingen op de daadwerkelijke betaaldatum.
- Het overzicht en de schenkingsstand omvatten alle registraties, ook als je die nog moet controleren. Per boeking blijft de toen geldende afspraak bewaard. Bij wijzigen kun je de afspraak ook op eerdere betalingen toepassen. Een schenking verlaagt alleen de schenkingsstand.
- Je kunt een schenking voor een specifieke maand boeken of automatisch laten verdelen. Na toewijzingen aan specifieke maanden verdeelt de app de overige bedragen over de oudste geregistreerde termijnen en daarna over de overige termijnen, ook in volgende jaren, tot aan de verwachte bedragen. Een overschot blijft zichtbaar bij **Schenkingen**. Deze interne verdeling staat los van de jaar- en betalings-pdf. Voor de schenkingen is er een afzonderlijk overzicht per kalenderjaar.
- Zonder bouwdepot rekent de prognose met hele maanden en de nominale jaarrente gedeeld door twaalf. Ook de eerste maand telt volledig mee. Extra aflossingen verlagen de rentebasis vanaf de volgende maand. De laatste termijn corrigeert afronding of lost het resterende bedrag af.
- Je kunt een al lopend bankdeel vanaf de huidige restschuld en resterende looptijd invoeren. De app kent dan geen eerdere betalingen. Gebruik de bankopgave voor de volledige historie.

## Bouwdepots

1. Voeg elk leningdeel apart toe via **Bouwdepots → Leningdeel toevoegen**. Kies Familie of Bank, geef elk deel een herkenbare naam en vink het bouwdepot aan. Als beheerder kun je ook bij een bestaande lening **Bouwdepot instellen** kiezen. Gebruik de hoofdsom inclusief het bouwdepot en geef het oorspronkelijke depotbedrag op.
2. Kies de berekening uit je overeenkomst. Bij **Alleen het opgenomen bedrag** verhoogt een opname de schuld. Bij **De hele lening** staat de volledige hoofdsom vanaf de start uit en vermindert een opname het saldo voor de rentevergoeding. Geef voor dit model ook het jaarlijkse vergoedingspercentage op. Vul 0 in als er geen vergoeding is.
3. Kies **Opname toevoegen** voor elke uitbetaling uit het depot. Registreer de datum, het bedrag en eventueel een omschrijving of factuurnummer. Open een opname om die te corrigeren. Het saldo en de prognose volgen automatisch. Bankdelen zijn afgeschermd voor de geldgever van een familielening.
4. De schatting per termijn gebruikt de jaarrente gedeeld door twaalf, gewogen naar de werkelijke kalenderdagen van de maand. De startdag, opnamedag en dag van een extra aflossing tellen mee. De reguliere aflossing verlaagt de basis voor de volgende termijn. De berekening van de geldverstrekker kan afwijken.
Bij **Bij de betaling in de volgende maand** voegt Familiehypotheek de rente aan het einde van elke maand toe aan het saldo. Dit bedrag levert tot de volgende betaaldag zelf rente op en verlaagt die betaling. De berekening rondt de rente over het beginsaldo en het renteverschil per opname apart op centen af. Bij **Direct met dezelfde termijn** verwerkt Familiehypotheek de vergoeding meteen.

5. Familiehypotheek trekt de depotvergoeding één keer af van de maandtermijn. Bij € 300 rente, € 500 aflossing en € 96 depotvergoeding betaal je € 704. De aflossing blijft € 500. Controleer de vergoeding met je afschrift en vul bij **Betaling na depotvergoeding** het werkelijk betaalde bedrag in. Een correctie van de vergoeding past de betaling automatisch aan. De vergoeding telt op dezelfde betaaldatum mee. Eerdere bevestigde betalingen behouden hun bedragen als je later een opname wijzigt. De jaartotalen in **Opnames en rente** en het bouwdepotoverzicht onder **Documenten** volgen de bevestigde betaaldatums.

De pdf's zijn hulpmiddelen. Controleer de [voorwaarden voor renteaftrek bij een familielening](https://www.belastingdienst.nl/wps/wcm/connect/nl/koopwoning/content/renteaftrek-hypotheek-lening-eigen-woning-familie-bv-buitenlandse-bank). Laat conceptovereenkomsten en afwijkingen van het aflossingsschema beoordelen. Vul gevraagde identificatienummers rechtstreeks bij de Belastingdienst in.

## Later hosten op Laravel Cloud

Kies een privérepository en een Flex-app met scale-to-zero in een passende regio. Koppel [Serverless Postgres](https://laravel.com/cloud/docs/resources/databases/postgres) en gebruik de verstrekte verbinding. Lokale SQLite-data verhuist niet vanzelf mee. Begin met een lege productiedatabase of migreer gecontroleerd zonder demoaccounts. Maak vooraf een back-up.

- Gebruik PHP 8.4 en Node 22 voor de build. Bouw met `composer install --no-dev --optimize-autoloader --no-interaction`, `npm ci` en `npm run build`.
- Stel APP_ENV=production, APP_DEBUG=false, DEMO_ENABLED=false, SESSION_SECURE_COOKIE=true, SESSION_ENCRYPT=true en APP_URL in op de definitieve HTTPS-URL. Gebruik een eigen duurzame APP_KEY als geheim in de omgeving. Commit geen .env of database.
- Gebruik DB_CONNECTION=pgsql met de gekoppelde databasegegevens. Laat sessies en cache in de database. Voer bij deployment `php artisan migrate --force` uit.
- Controleer vóór echt gebruik de toegangsrechten met aparte testaccounts en test het terugzetten van een back-up. De uitnodigingen worden als links gekopieerd. Er is geen geautomatiseerde e-mailverzending of herstelmail voor vergeten wachtwoorden.
- Bekijk de [actuele prijzen en verbruikslimieten](https://laravel.com/cloud/pricing) voor de kosten van het abonnement, de rekentijd en de opslag.

## Controle

```sh
php artisan test
npm run build
```

De tests gebruiken standaard tijdelijke SQLite-opslag. Een test met PostgreSQL vereist een aparte lege testdatabase. Gebruik daarvoor nooit een database met gegevens die je wilt behouden.
