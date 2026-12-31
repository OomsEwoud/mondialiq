# MondialIQ · vrijgave van de eerste pilot

**Besluit: publieke vrijgave geblokkeerd.** De lokale versie is klaar voor beoordeling op een afgeschermde testomgeving. Er is geen deployment uitgevoerd. Begin met één competitie waarvoor dekking, gebruiksrechten, quotum en voldoende recente uitslagen zijn bevestigd. Een volledig getraind ML-model is geen lanceringsvoorwaarde.

## 1. Kwaliteit en beveiliging

De workflows voor push en pull request krijgen alleen leesrechten. Ze gebruiken de lockbestanden, valideren Composer, controleren afhankelijkheden, genereren routes, bouwen de frontend en testen met PHP 8.5, Node 22 en Python 3.12. De integratiejob voert de migraties uit op afzonderlijke SQLite- en MySQL 8.4-databases en leest een echte Laravel-export in Python. Het betreft een nieuwe database. Een upgrade met bestaande gegevens vereist een aparte stagingproef.

Een herhaalde MySQL-proef vond een verouderde transactieweergave bij twee gelijktijdige keuzes. Een concurrerende eerste opslag kon de unieke sleutel op gebruikersvoorkeuren raken. De service vergrendelt de gebruiker nu vóór het lezen van de competitiecontext, controleert de actuele boostregels met vergrendelde rijen en leest de standaardzichtbaarheid zonder impliciete schrijfactie. De voorkeurenpagina kan dezelfde voorkeur veilig opnieuw opvragen. De databaseconstraint blijft bestaan. De procesproef draait ook met een bestaande privévoorkeur.

De dependencycontrole rapporteerde aanvankelijk 221 Composer-meldingen bij 39 pakketten en 17 npm-meldingen. Na updates gaven Composer, npm en pip-audit geen bekende meldingen voor de gecontroleerde afhankelijkheden. Eén geblokkeerde OpenAI-integratie is vervangen door een kleine Laravel HTTP-client voor handmatig gebruik. De tests gebruiken een gesimuleerde respons. Filament levert nieuwe JS, CSS en fonts. Het geïnstalleerde lokale Inter-lettertype vervangt ook de externe fontaanvraag. Controleer het beheerpaneel en de assets op staging. Een gegenereerde regel in Filament file-upload.js bevat eindspatie. Bewerk dat bestand niet handmatig.

## 2. Kalender en liveverwerking

Stel `API_FOOTBALL_COMPETITIONS` expliciet in, bijvoorbeeld `39:2026` voor een seizoen met startjaar 2026. Zonder expliciete selectie blijven oudere schermen een ruimere terugval gebruiken. De wedstrijdselectie, competitiepagina's, lokale publicatie en startpagina volgen de paren. Bij meerdere seizoenen voor dezelfde competitie kiest de detailpagina het hoogste beschikbare ingestelde seizoen. Historische importparen horen uitsluitend in `ML_FOOTBALL_COMPETITIONS`. Ook een gedeeltelijke import reserveert het paar. Controleer bij seizoenswissel team-ID's, speelschema en conflicten vóór activatie.

Kalendercontrole weigert vreemde paren, dubbele ID's en onvolledige herstelbatches. Een verdwenen duel krijgt geen verzonnen uitslag. Bij een conflict met bestaande keuzes blijft de wedstrijd beschermd. Controleer de provider-ID, teams en aftrap en herhaal de mislukte fase. Reeds verwerkte batches kunnen behouden blijven. Tijdstippen in het wedstrijdveld volgen de Brusselse lokale klok, bewijs gebruikt een expliciete offset. Verifieer oude seizoenen rond zomer- en wintertijd. De browser vernieuwt zichtbare wedstrijden rond de aftrap en tijdens het spel en kan ook de overgang naar de eindstand ophalen. De browser leest Laravel, niet de provider.

De scheduler controleert de kalender dagelijks, referentiegegevens en standen elk uur, live elke minuut en voor- en naverwerking elke vijf minuten. Dit zijn controles, geen garantie op zoveel externe calls. Externe voorspellingen staan standaard aan. Odds zijn optioneel via het [Football Data Center](football-data-center.md) of vóór de eerste opslag via `API_FOOTBALL_MARKET_SYNC_ENABLED=true`. Handmatige opdrachten blijven beschikbaar. Referentiegegevens en liveverwerking verbruiken nog steeds quotum. Meet een volledige speeldag per endpoint. Schakel geen tweede competitie in als het resterende quotum de liveperiode niet dekt.

## 3. Bronnen en herstel

| Bron | Dekking, kwaliteit en kosten | Besluit |
|---|---|---|
| [API-Football](https://www.api-football.com/terms) | Live, kalender en resultaten verschillen per abonnement en seizoen. De [prijzenpagina](https://www.api-football.com/pricing) noemt 100 aanvragen per dag voor het gratis plan. Het werkelijke account en de dekking zijn onbekend. | Toegang bewijst geen publicatierecht. Bevestig hergebruik, bewaartermijn, afgeleide resultaten, logo's en commerciële rechten per competitie. De standaardreserve van 500 blokkeert normale taken bij een kleiner bekend saldo. Kies na meting een passende positieve reserve en houd ruimte voor eindstanden. |
| [OpenFootball](https://github.com/openfootball/football.json) | Publiek domein volgens het project. [Vaste Engelse jaargang 2022/23](https://github.com/openfootball/football.json/blob/d2e7f3a19cc33c927bc094a6206e6251475cfa20/2022-23/en.1.json) bevat 380 duels, twintig teams en elke gerichte combinatie één keer. Geen API-kosten. | Alleen geïsoleerde broncontrole. De momentopname bewijst geen originele beschikbaarheid, geen provider-ID-koppeling en geen merkrechten. |
| [StatsBomb Open Data](https://github.com/statsbomb/open-data) | Geselecteerde competities en seizoenen met events en schotgegevens. Dekking wisselt, naamsvermelding en logovoorwaarden gelden. | xG uitsluitend onderzoeken na rechtencontrole en versiegebonden dekkingsmeting. Geen commerciële vrijgave of import. |
| [Football-Data](https://www.football-data.co.uk/data.php) | Historische CSV's met uitslagen en odds. Boekmakers en kolommen verschillen per jaar. Tijdstip van de prijs is niet altijd aantoonbaar. | Geen import. Eerst licentie, commerciële toepassing, marktdefinitie en vastlegging vóór het voorspeltijdstip aantonen. |

Voor de gecontroleerde jaargang draait vanuit de projectmap `python -m ml.openfootball PAD_NAAR_EN_1_JSON`. De SHA-256 en competitie moeten overeenkomen. Het manifest in `ml/data/openfootball` bevat de bronversie en `production_eligible=false`. Een identiek bestand hergebruikt de bestaande snapshot. Afwijkende inhoud stopt de verwerking. Bewaar bij fouten de oude versie, controleer de bron opnieuw en herhaal met dezelfde hash. Er is geen databaseverbinding. Voor de aparte API-pijplijn blijven [importplan en audit](ml/ml-historical-data-pipeline.md) van kracht. Geen nieuwe historische API-aanvragen, trainingsrun of herberekening.

## 4. Lokaal basismodel

`poisson-1` berekent per wedstrijd twee doelpuntgemiddelden uit thuis- en uitprestaties binnen dezelfde competitie en hetzelfde seizoen. Aanval en tegendoelpunten krijgen elk vijf fictieve wedstrijden op competitiegemiddelde om kleine steekproeven af te remmen. De intensiteiten liggen tussen 0,15 en 5. Het rooster van 0 tot 20 goals per team wordt genormaliseerd. De getoonde score is de waarschijnlijkste score binnen de gekozen 1X2-uitkomst.

Minimaal tien bruikbare FT-duels, vier uur marge na hun aftrap en vóór de berekening vastgelegde resultaten zijn vereist. Demodata tellen niet mee. De doelwedstrijd moet binnen een dag beginnen en de kalender mag maximaal 26 uur oud zijn. De eerste speeldagen of kleine bekers kunnen dus zonder voorspelling blijven. Het bewijs bevat versie, invoerhash, parameters, aftrap, teams en tijdstip. Een hash alleen reconstrueert geen later gewijzigde brontabel. Bewaar voor reproduceerbare experimenten ook de onveranderde invoersnapshot.

Het model veronderstelt onafhankelijke doelpunten en kent geen blessure- of opstellingseffect. Er is nog geen gemeten livewinst. De bestaande [Python-pijplijn](../ml/README.md) behoudt de strikte chronologische beschikbaarheidscontrole, validatie en walk-forward-evaluatie. Onderzoek eerst Elo, rustdagen, wedstrijdcongestie en vorm met vaste tijdgrenzen. Test Dixon-Coles voor lage scores en daarna logistische regressie, Random Forest of boosting op identieke vensters. Gebruik promotie, degradatie en xG alleen met gecontroleerde bronmapping. Stel XGBoost, LightGBM en ensembles uit tot eenvoudige modellen aantoonbaar tekortschieten.

## 5. Publicatie en prestatiemeting

Elke vijftien minuten draait de lokale publicatie met schedulerlock. Een transactie controleert opnieuw de wedstrijd en de deadline. Een bestaande AI-keuze blijft intact. Een verplaatsing produceert geen tweede keuze. Het nieuwe detailpaneel verbergt ongeldig bewijs en uitgestelde of geannuleerde duels. Reeds toegekende punten en klassementsversies veranderen niet door deze evaluatie. De aparte validatiejob draait elke vier uur. Bewijs en applicatiecontroles beschermen niet tegen een beheerder met onbeperkte schrijfrechten. Bewaar onafhankelijke back-ups en beperk databasebeheer.

Op de ranglijst staan livegroepen per model, competitie en seizoen. Alleen beoordeelbare publicaties met geldige kansen en score tellen mee voor deze modeltabel. De bredere klassementsteller kan afwijken. Meet de meest waarschijnlijke uitkomst, multiclass Brier als som van drie kwadratische fouten, negatieve natuurlijke logkans met ondergrens 1e-15, gewogen kalibratiefout in tien intervallen van de hoogste kans, gemiddelde absolute afwijking per team en exacte score. Bij verliesmaten is lager beter. Toon altijd het aantal duels. Vergelijk geen modellen op basis van verschillende wedstrijdselecties. Historische en experimentele cijfers blijven buiten deze tabel.

## 6. Gebruikerservaring en privacy

Groepseigenaars moeten vóór accountverwijdering overdragen of sluiten. Overdracht en vertrek controleren het lidmaatschap onder lock. Privékeuzes tellen niet mee in andermans openbare overzicht. Oude avatars worden na de transactie opgeruimd. De anonieme startpagina toont beschikbare kalenders, herkenbare voorbeeldcijfers en een privacyverwijzing. De externe pixel is verwijderd. Laat `ATBOUND_SITE_ID` leeg. Een optionele embed is beperkt tot een eerste anonieme homepage zonder query en vereist toestemming. Test vóór eventuele activering ook intrekking en navigatie binnen Inertia. Laat tracking uit zolang die controle ontbreekt.

Chrome op 375 en 1440 pixels gaf leesbare inhoud zonder horizontale pagina-overloop op home, privacy en login. Wedstrijden en ranglijst stuurden gasten naar login. De test gebruikte een aparte SQLite-database en de gebouwde assets. Controleer op staging nog ingelogde flows, toetsenbord, focus, schermlezer, Safari en Firefox. De privacytekst en delen van de navigatie zijn nog Engels. Leg de echte contactpersoon, gegevensstromen, grondslagen, verwerkers, retentie, back-upverwijdering en rechtenverzoeken vast vóór openbare registratie.

## 7. Vrijgave en herstel

### Lokale bewijsstukken

| Controle | Resultaat |
|---|---|
| Laravel SQLite en MySQL | Elk 673 tests en 16.537 assertions geslaagd, tegenover 662 en 16.432 bij de start |
| Twee processen tegen gedeeld bestand of MySQL | Na correctie acht proeven per database, vier zonder voorkeur en vier privé. Elke proef precies één opgeslagen keuze, één geweigerde boost en juiste zichtbaarheid |
| Python | 108 geslaagd, inclusief twee nieuwe broncontroles |
| Export | Laravel JSONL gelezen door Python op beide databases. CI verwacht twee wedstrijden in een nieuwe testdatabase |
| Frontend | Types, ESLint, Prettier en productiebuild geslaagd. Vite waarschuwt voor chunks groter dan 500 kB |
| Backend | Pint, Composer-validatie en advisories geslaagd. npm ci lokaal alleen als dry-run gecontroleerd. De GitHub-run zelf is nog niet uitgevoerd |

### Openstaande vrijgavevoorwaarden

Onderstaande tijd is een planningsraming voor één ontwikkelaar bij beschikbare toegang en bestaande hosting. Externe wachttijd en onverwachte herstelwerkzaamheden vallen erbuiten.

| Prioriteit | Werk en meetbaar bewijs | Afhankelijkheid en risico | Raming |
|---|---|---|---|
| Blokker | Schriftelijke dekking voor weergave en opslag, één geldige competitie, werkend dagbudget en gecontroleerde tijdzone | Leverancier en rechthebbenden. Zonder akkoord geen publicatie | 0,5–1 dag plus wachttijd |
| Blokker | Groene externe CI, migratie op afgeschermde kopie en geslaagde terugzetproef. Identieke aantallen gebruikers, keuzes, punten en historische rangen | Toegang hosting, schijfruimte en back-ups. Voorkom verlies van bewijs | 1–2 dagen |
| Blokker | HTTPS, veilige sessies, herstelmail, 2FA, accountverwijdering, callback en weigering per aangeboden OAuth-provider. Privacytekst goedgekeurd | DNS, productieachtige mail en testaccounts. Geen open registratie bij falen | 1–2 dagen |
| Blokker | Een volledige speeldag met werkende planning, alert en resultaatcontrole. Geen dubbele of te late publicaties, alle gemiste voorspellingen verklaard | Werkelijk programma, providerbudget, voldoende eerdere uitslagen | 1 dag plus speeldag |
| Voor opening | Mobiele kernflows, fouttoestanden, Nederlandse kernteksten, toetsenbord en belastingstest | Representatieve data. Streef bij 25 gelijktijdige lezers gedurende 10 minuten naar p95 onder 750 ms en minder dan 1% serverfouten | 1–2 dagen |

Reken op ongeveer **5–8 werkdagen** en de externe wachttijd. Herzie de raming na de eerste stagingproef. Geen nieuw abonnement afgesloten. De lokale voorspelling heeft geen prijs per modelaanroep. Kosten voor hosting, datalicentie, mail, CI-minuten, opslag en back-ups zijn nog niet vastgesteld. Gebruik bij voorkeur de bestaande PHP-host met MySQL, persistente Laravel-cache met locks, cron en één bewaakte worker. Een Python-webserver is overbodig voor deze pilot.

### Procedure na afzonderlijke toestemming

1. Maak een afzonderlijke release-directory. Controleer PHP 8.5 met PDO, Node 22 tijdens build, en Python 3.12 voor offline evaluatie. Installeer vanuit de lockbestanden met `composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction`, `npm ci` en `npm run build`. Controleer manifest en Filament-assets. Sluit `public/hot`, lokale testdata, snapshots en geheimen uit. Laat uitsluitend `public/` door de webserver bedienen. Bij gebruik van SSR ook `npm run build:ssr` en de lokale SSR-service controleren.
2. Configureer via de host `APP_ENV=production`, `APP_DEBUG=false`, bestaande applicatiesleutel, definitieve HTTPS-URL, veilige cookies, correcte proxyheaders, beperkte schrijfrechten en gescheiden database-, cache- en mailconfiguratie. Controleer dat rate limits de juiste client zien en logs geen codes, berichten of sleutels bevatten. Test ontvangst en hergebruik van verlopen codes, ongeldige callbacks en gebruikers zonder wachtwoord.
3. Pauzeer mutaties, scheduler en workers. Maak een versleutelde database- en uploadback-up buiten de server. Zet terug in een geïsoleerde omgeving. Vergelijk groepen, leden, privacy, punten, publicatiehashes en klassementen. Leg hersteltijd en maximaal gegevensverlies vast. Voorstel voor de pilot is herstel binnen vier uur en maximaal één uur verlies via logarchivering. Verifieer dit met de host.
4. Controleer `php artisan migrate:status`. Alleen na vrijgave van de getoonde migraties volgt `php artisan migrate --force`. De P0-migratie `2026_12_26_000001_add_prediction_evidence.php` voegt twee nullable bewijsvelden en rangschikkingsversie 1 voor bestaande groepen toe. Deze pilot vereist geen extra datamigratie. Geen backfill, seed, replay of automatische herberekening. Vergelijk dezelfde controletotalen opnieuw en controleer `php artisan predictions:compare-rankings`.
5. Controleer gedeelde opslag, publieke avatarlink, configcache en routes. Wissel atomair van release. Herstart workers met `php artisan queue:restart` onder een procesbeheerder. Controleer de ingestelde queue, een testjob, retries en `php artisan queue:failed`. Plan één cron per minuut voor `php artisan schedule:run`. Verifieer met `php artisan schedule:list` dat oude AI-crons ontbreken.
6. Verifieer eerst `php artisan football:api-status`, `php artisan football:sync live --dry-run` en `php artisan predictions:publish-local --dry-run`. Controleer referentiedata en kalender na goedgekeurde initiële synchronisatie. Open schrijfacties pas na vergelijking van de gegevens. Test registratie, uitnodiging, boost, publicatie vóór aftrap, sluiting bij aftrap, uitstel, eindstand en een herhaalde verwerking. Gebruik voor synthetische scenario's uitsluitend staging.
7. Laat een onafhankelijke monitor elke vijf minuten HTTPS en `php artisan football:health` controleren. Bewaar exitcode, tijdstip en geaggregeerde tellingen. Alarmeer bij uitblijvende metingen, onbekend of uitgeput quotum, lege kalender, publicatiefouten, een cyclus ouder dan 35 minuten, livegegevens ouder dan vijf minuten, vertraagde start, ontbrekende eindscore of ontbrekende publicatie binnen één uur. De laatste controle kijkt naar aanwezigheid van bewijs. Geldigheid wordt afzonderlijk getoetst in de prestatiemeting. Controleer ook cacheverlies, klokafwijking, schijfruimte, wachtrijleeftijd en trage SQL. Oefen één opzettelijke uitval op staging en controleer de melding en het herstel.

**Terugval.** Bij verkeerde identiteiten, afwijkende punten, lekkende privékeuzes of publicatie na sluiting onmiddellijk schrijvers, cron en workers pauzeren. Bewaar de incidentgegevens. Wissel terug naar de laatst geteste compatibele release en bouw de configuratiecache opnieuw op. Laat oude schrijvers uit zolang ze het nieuwe bewijs niet respecteren. Geen automatische down-migratie of oude database over nieuwe keuzes zetten. Bij gegevensschade eerst geïsoleerd herstellen en verschillen per wedstrijd beoordelen. Heropen na expliciete vrijgave en herhaalde controle.

## 8. Verbetercyclus

- Per cyclus controleert de verwerking bron-ID, seizoen en tijd. Publiceer één keuze, registreer ontbrekende dekking, koppel de definitieve reguliere uitslag en meet alleen geldige publicaties.
- Wekelijks vergelijkt de beheerder dekking, Brier, log loss en kalibratie met het vorige venster per competitie. Controleer bij terugval eerst bronwijzigingen, datavertraging en gewijzigde wedstrijdmix. Registreer ook foutmeldingen, feedback, aandeel nieuwe gebruikers met een eerste keuze en terugkeer in week twee. Gebruik geaggregeerde cijfers en leg de meetgrondslag vast.
- Leg vóór een experiment codeversie, bronhash, features, parameters, trainingsgrens, validatievenster, onaangeroerde testperiode en doelselectie vast. Sla schaduwuitkomsten met hun eigen tijdstempel apart op. Koppel uitsluitend identieke wedstrijd-ID's en tijdgrenzen. Rapporteer ook ontbrekende paren. Een achteraf berekende voorspelling blijft een backtest.
- Voorgestelde promotiecriteria voor een eerste 1X2-proef zijn minimaal 200 gepaarde wedstrijden over minimaal acht speelweken, minstens 95% dekking van de vooraf gekozen selectie, minstens 1% lagere gemiddelde log loss, geen hogere Brier en maximaal 0,02 verslechtering van de kalibratiefout. Controleer per competitie en per helft van het venster op terugval en beoordeel onzekerheid met per speelweek gegroepeerde intervallen. Bij onvoldoende bewijs blijft de bestaande versie actief.
- Een tweede versie vereist menselijke goedkeuring, een afzonderlijke release en een bewaard vorig model. Alleen toekomstige wedstrijden mogen de nieuwe versie krijgen. Er draait nog geen parallel schaduwmodel. Er is geen automatische promotie. Pas na bewezen retentie en beheersbare kosten is een organisatorenpilot zinvol.

## Reviewgroepen en voorgestelde commitberichten

De lijst omvat de gedeelde werkboom inclusief de eerdere P0-bestanden. Splits overlappende wijzigingen per onderdeel en test de combinatie vóór vrijgave. Er zijn geen commits gemaakt.

**Actualiseer afhankelijkheden en automatiseer kwaliteitscontroles**

- `.github/workflows/lint.yml`
- `.github/workflows/tests.yml`
- `app/Services/Prediction/OpenAiResponseClient.php`
- `composer.json`
- `composer.lock`
- `ml/requirements-dev.txt`
- `package-lock.json`
- `public/css/filament/filament/app.css`
- `public/fonts/filament/filament/inter/index.css`
- `public/fonts/filament/filament/inter/inter-cyrillic-ext-wght-normal-RDJLJC7W.woff2`
- `public/fonts/filament/filament/inter/inter-cyrillic-wght-normal-AEIMKLZJ.woff2`
- `public/fonts/filament/filament/inter/inter-greek-ext-wght-normal-VYKKCRCB.woff2`
- `public/fonts/filament/filament/inter/inter-greek-wght-normal-BLU4I5SU.woff2`
- `public/fonts/filament/filament/inter/inter-latin-ext-wght-normal-UHIVCJJC.woff2`
- `public/fonts/filament/filament/inter/inter-latin-wght-normal-BYOWESKO.woff2`
- `public/fonts/filament/filament/inter/inter-vietnamese-wght-normal-WBZBF442.woff2`
- `public/js/filament/actions/actions.js`
- `public/js/filament/filament/app.js`
- `public/js/filament/forms/components/builder.js`
- `public/js/filament/forms/components/checkbox-list.js`
- `public/js/filament/forms/components/code-editor.js`
- `public/js/filament/forms/components/color-picker.js`
- `public/js/filament/forms/components/date-time-picker.js`
- `public/js/filament/forms/components/file-upload.js`
- `public/js/filament/forms/components/js-field.js`
- `public/js/filament/forms/components/key-value.js`
- `public/js/filament/forms/components/markdown-editor.js`
- `public/js/filament/forms/components/repeater.js`
- `public/js/filament/forms/components/rich-editor.js`
- `public/js/filament/forms/components/select.js`
- `public/js/filament/forms/components/slider.js`
- `public/js/filament/forms/components/tags-input.js`
- `public/js/filament/forms/components/text-input/password-reveal.js`
- `public/js/filament/forms/components/textarea.js`
- `public/js/filament/forms/components/toggle-buttons.js`
- `public/js/filament/notifications/notifications.js`
- `public/js/filament/schemas/components/js-component.js`
- `public/js/filament/schemas/components/tabs.js`
- `public/js/filament/schemas/components/wizard.js`
- `public/js/filament/schemas/schemas.js`
- `public/js/filament/support/support.js`
- `public/js/filament/tables/components/columns/checkbox.js`
- `public/js/filament/tables/components/columns/select.js`
- `public/js/filament/tables/components/columns/text-input.js`
- `public/js/filament/tables/components/columns/toggle.js`
- `public/js/filament/tables/tables.js`
- `public/js/filament/widgets/components/chart.js`
- `public/js/filament/widgets/components/js-widget.js`
- `public/js/filament/widgets/components/stats-overview/stat/chart.js`
- `resources/css/app.css`

**Documenteer vrijgave, bronnen en herstel**

- `README.md`
- `docs/commands.md`
- `docs/lancering.md`
- `docs/ml/ml-historical-backtest.md`
- `docs/ml/ml-historical-data-pipeline.md`
- `docs/projectaudit-en-roadmap.md`
- `ml/README.md`

**Borg puntentoekenning en lokale publicatie**

- `app/Actions/League/CalculateRankingsAction.php`
- `app/Console/Commands/CompareGroupRankings.php`
- `app/Console/Commands/GenerateAiPredictions.php`
- `app/Console/Commands/PublishForecasts.php`
- `app/Console/Commands/ValidatePredictions.php`
- `app/Filament/Resources/Fixtures/FixtureResource.php`
- `app/Filament/Resources/Fixtures/Pages/EditFixture.php`
- `app/Filament/Resources/Fixtures/RelationManagers/PredictionsRelationManager.php`
- `app/Filament/Resources/Fixtures/Tables/FixturesTable.php`
- `app/Http/Controllers/Pages/UserPredictionsController.php`
- `app/Http/Requests/Leagues/UpdateLeagueRequest.php`
- `app/Http/Requests/Predictions/StoreMatchPredictionRequest.php`
- `app/Http/Resources/MatchDetailsResource.php`
- `app/Models/Fixture.php`
- `app/Models/Prediction.php`
- `app/Models/Scoreboard.php`
- `app/Services/League/LeaderboardService.php`
- `app/Services/League/LeagueShowService.php`
- `app/Services/Prediction/AiPredictionService.php`
- `app/Services/Prediction/AiPublication.php`
- `app/Services/Prediction/AiRankingService.php`
- `app/Services/Prediction/LiveModelMetrics.php`
- `app/Services/Prediction/LocalPoisson.php`
- `app/Services/Prediction/UserPredictionScoringService.php`
- `app/Services/Prediction/UserPredictionService.php`
- `bootstrap/app.php`
- `config/database.php`
- `database/migrations/2026_12_26_000001_add_prediction_evidence.php`
- `routes/console.php`

**Isoleer en valideer historische bronnen**

- `app/Console/Commands/ExportMlFixtures.php`
- `app/Console/Commands/MlData.php`
- `app/Services/MachineLearning/FixtureDatasetExporter.php`
- `app/Services/MachineLearning/HistoricalDataAudit.php`
- `app/Services/MachineLearning/HistoricalDataImporter.php`
- `app/Services/MachineLearning/HistoricalManifest.php`
- `ml/openfootball.py`
- `ml/tests/test_openfootball.py`

**Bewaak kalenderselectie en livegegevens**

- `app/Console/Commands/FootballHealth.php`
- `app/Http/Controllers/Pages/CompetitionController.php`
- `app/Http/Controllers/Pages/CompetitionsController.php`
- `app/Http/Controllers/Pages/DashboardController.php`
- `app/Http/Controllers/Pages/HomeController.php`
- `app/Http/Controllers/Pages/MatchDetailsController.php`
- `app/Queries/Fixture/FixtureQuery.php`
- `app/Services/Fixture/FixtureService.php`
- `app/Services/Fixture/LiveFixtureService.php`
- `app/Services/Football/CompetitionSyncService.php`
- `app/Services/Football/FixtureSyncService.php`
- `app/Support/Competition/CompetitionContext.php`
- `config/api-football.php`

**Bescherm accounts en groepsoverdracht**

- `app/Http/Controllers/Leagues/LeaveLeagueController.php`
- `app/Http/Controllers/Leagues/RemoveLeagueMemberController.php`
- `app/Http/Controllers/Leagues/ShowLeagueMemberPredictionsController.php`
- `app/Http/Controllers/Leagues/ShowLeagueMembersController.php`
- `app/Http/Controllers/Leagues/ShowLeagueSettingsController.php`
- `app/Http/Controllers/Leagues/TransferLeagueOwnershipController.php`
- `app/Http/Controllers/Settings/ConfirmSocialLinkController.php`
- `app/Http/Controllers/Settings/DeleteAccountController.php`
- `app/Http/Controllers/Settings/EditAccountController.php`
- `app/Http/Controllers/Settings/SendDeletionCodeController.php`
- `app/Http/Controllers/Settings/UpdateAccountController.php`
- `app/Http/Controllers/Socialite/CallbackController.php`
- `app/Http/Requests/Settings/ConfirmSocialLinkRequest.php`
- `app/Http/Requests/Settings/ProfileDeleteRequest.php`
- `app/Http/Requests/Settings/ProfileUpdateRequest.php`
- `app/Models/User.php`
- `config/services.php`
- `routes/settings.php`

**Toon modelprestaties en vernieuw zichtbare wedstrijden**

- `resources/js/components/app/mondialiq-logo.tsx`
- `resources/js/components/footer/footer.tsx`
- `resources/js/components/home/competitions-section.tsx`
- `resources/js/components/home/faq-section.tsx`
- `resources/js/components/home/how-it-works-section.tsx`
- `resources/js/components/home/live-matches.tsx`
- `resources/js/components/home/match-analysis-section.tsx`
- `resources/js/components/home/prediction-preview.tsx`
- `resources/js/components/matches/match-list.tsx`
- `resources/js/components/matches/prediction/prediction-score-fields.tsx`
- `resources/js/components/user/delete-user.tsx`
- `resources/js/components/user/update-profile-information-form.tsx`
- `resources/js/hooks/use-match-refresh.ts`
- `resources/js/pages/home.tsx`
- `resources/js/pages/leaderboards.tsx`
- `resources/js/pages/match-details.tsx`
- `resources/js/pages/privacy.tsx`
- `resources/js/pages/scoring-guide.tsx`
- `resources/js/pages/settings/profile.tsx`
- `resources/js/types/ai-ranking.ts`
- `resources/js/types/match-details.ts`
- `resources/views/app.blade.php`

**Test publicatie, privacy, kalender en concurrency**

- `tests/Feature/AiPredictionServiceTest.php`
- `tests/Feature/Auth/SocialiteCallbackTest.php`
- `tests/Feature/CompetitionContextTest.php`
- `tests/Feature/ExampleTest.php`
- `tests/Feature/FixtureDataSchedulerTest.php`
- `tests/Feature/FixtureServiceTest.php`
- `tests/Feature/FootballCompetitionConfigTest.php`
- `tests/Feature/FriendsLeagueFlowTest.php`
- `tests/Feature/GenerateAiPredictionCommandTest.php`
- `tests/Feature/HistoricalMlDataTest.php`
- `tests/Feature/LeaderboardsPageTest.php`
- `tests/Feature/ScoreboardScoringTest.php`
- `tests/Feature/Settings/ProfileUpdateTest.php`
- `tests/Feature/UserPredictionsTest.php`
- `tests/Feature/ValidatePredictionsCommandTest.php`
- `tests/Integration/ConcurrentBoost.php`
