# Football Data Center

## Besluit voor de pilot

Start met één gecontroleerd competitie-seizoen en meet een volledige speeldag voordat tien competities worden geactiveerd. De nieuwe voorspellingscontrole draait standaard ook als odds uitstaan. Er is geen echte providerdata opgehaald voor deze audit. De tellingen hieronder komen uit HTTP-fakes of zijn expliciete rekenvoorbeelden.

De ontwerpkeuzes volgen [de v3-documentatie](https://www.api-football.com/documentation-v3), [de gids voor quotagebruik](https://www.api-football.com/news/post/how-to-optimize-api-sports-calls-and-quota-usage) en [de gids voor competitiegegevens](https://www.api-football.com/news/post/how-to-get-all-data-from-a-league-with-api-football). Controleer de werkelijke contractlimieten en seizoensdekking vóór ingebruikname.

## Bevindingen en ingrepen

| Pad | Bevinding en keuze |
|---|---|
| FootballApiService, FootballApiContext en FootballApiBudget | Cacheverlies en parallelle workers mogen het budget niet herstellen. Reserveer vóór iedere poging in SQL per account, maximaal twee pogingen. Verlaag capaciteit bij strengere headers, respecteer 429 en Retry-After, blokkeer redirects. Late antwoorden van gisteren verhogen het nieuwe dagbudget niet. Gebruik een gedeeld cachestore met locks voor identieke requests. |
| FixtureEndpoints en FixtureSyncService | ID-batches van maximaal twintig behouden de gecombineerde details. Alleen bij meer dan twintig reeds live wedstrijden in twee tot twintig competities met statistieken uit gebruikt de scheduler het live-filter. Ontbrekende fixtures gaan alsnog per ID-batch, onder meer bij het eindsignaal. Geen geplande livepoll vóór de aftrap. De handmatige legacy-opdracht behoudt haar eerdere voorvenster. Bij reserve daalt de frequentie. Finale controle heeft begrensde pogingen. |
| CompetitionSyncService en LeagueService | Lokale seizoenmetadata met coverage vervangt zoekrequests in het paneel. Bekend ontbrekende dekking blokkeert de betreffende sync. Onbekende dekking blijft voor bestaande operationele paden bruikbaar. Blessures en archiefdetails vereisen expliciete dekking. Blessures worden alleen als aantallen opgeslagen. |
| PrematchSyncService, OddsEndpoint | Een groepsopdracht is geen enkele HTTP-poging bij paginatie. Volledig vervallen groepen gebruiken competitie, seizoen en UTC-datum. Het gemeten pagina-aantal stuurt zeven dagen de volgende keuze. De test met twee fixtures telt eerst drie groepspagina's en bij de volgende verversing twee individuele pogingen. Handmatig recent venster maximaal zeven dagen. |
| H2H en standen | Geen automatische H2H-calls. Lokale uitslagen bieden slechts een gedeeltelijke reeks bij ontbrekende seizoenen. Een handmatige lookup blijft mogelijk met lange cache. Behoud de officiële stand vanwege sancties en tiebreakers. |
| HistoricalDataImporter en RunFootballImport | Hergebruik het opgeslagen seizoen en de volgende rij. Controleer identiteit, score en checksums bij verrijking. Selecteer statistieken en spelers samen als beide nodig zijn. Een voltooide basisimport kan eenmaal worden uitgebreid. Reeds verrijkte datasets worden niet stilzwijgend vervangen. |
| Publieke pagina's, Filament en ML | Het beheer leest lokale tabellen. De browser kan geen provider-URL of vrije query opgeven. Een archief is geen bewijs dat gegevens destijds beschikbaar waren. De bestaande export-, cutoff- en trainingscontroles blijven van toepassing. |

## Gemeten pogingen en capaciteit

De referentie voert de eerdere ID-bundeling via dezelfde HTTP-client uit. De nieuwe route gebruikt de schedulerselectie met volledige live-respons, statistieken uit, geen storingen en koude cache. Per cel staat het aantal pogingen per minuutcontrole vóór en na. Dit meet de livecomponent, geen dagtotaal van alle endpoints.

| Wedstrijden tegelijk per competitie | 5 competities | 10 competities | 20 competities |
|---|---:|---:|---:|
| Geen | 0 → 0 | 0 → 0 | 0 → 0 |
| Normaal, één | 1 → 1 | 1 → 1 | 1 → 1 |
| Druk, vijf | 2 → 1 | 3 → 1 | 5 → 1 |

Met statistieken aan blijft de ID-route bij drukte op respectievelijk 2, 3 en 5 pogingen per controle. Voor tien competities met warme metadata en vijf seizoenen met elk één testwedstrijd telde de importer 50 basisrequests, daarna 0 extra na cacheverlies. Afbreken na rij één van twee en hervatten kostte samen één request. Basis en latere verrijking van één wedstrijd kostten samen twee. Deze kleine datasets bewijzen geen doorvoersnelheid voor volledige seizoenen.

**Dagprognose voor PRO.** Rekenvoorbeeld met tien competities, tien kalendercalls, twintig overige metadata- en standencalls, honderd vervallen externe voorspellingen en zonder odds of blessures. Voor tien wedstrijden rekenen we tien opstellingscalls en één eindbatch. Voor vijftig wedstrijden rekenen we vijftig opstellingscalls en drie eindbatches. De livevensters duren 120 minuten per blok. Deze aannames zijn instelbaar in de planning en geen gemeten gemiddelden.

| Scenario | Berekening met statistieken | Pogingen | Resterend van 7.500 |
|---|---|---:|---:|
| Vandaag geen wedstrijden, wel toekomstige tips | 30 + 100 | 130 | 7.370 |
| Normaal, één blok met tien wedstrijden | 130 + 10 + 1 + 120 | 261 | 7.239 |
| Druk, vijf blokken met elk vijftig wedstrijden | 130 + 5 × (50 + 3 + 120 × 3) | 2.195 | 5.305 |

Zonder live-statistieken en bij volledige live-antwoorden daalt het laatste voorbeeld naar 995. Houd apart marge voor ontbrekende antwoorden, latere correcties, retries, extra spelersprofielen en paginatie. Met 380 afgewerkte wedstrijden en warme metadata kost een nieuw seizoen theoretisch 1 + 19 aanvragen inclusief gebundelde details, dus 1.000 voor vijftig zulke seizoenen vóór retries. Start met alleen resultaten. Het paneel toont onbekende detailkosten zolang de wedstrijdaantallen ontbreken.

Bij standaard PRO stopt achtergrondwerk vanaf 1.875 resterende aanvragen. De gereserveerde 500 zijn daarin inbegrepen. De lokale minuutgrens start op 60, met ruimte voor prioritaire verwerking. Een lagere providerlimiet primeert. Zonder dagheader geldt standaard maximaal 60 lokale pogingen per UTC-dag. Nieuwe beheerjobs wachten bij onbekende capaciteit voor externe verwerking. Een lokale teller kan andere gebruikers van dezelfde sleutel pas na ontvangst van headers meenemen.

## Beheer en ingebruikname

1. Controleer back-up, bestaande migraties, gedeelde cachelocks, databasewachtrij en één scheduler. Gebruik eerst staging met geïsoleerde data. Migreer vóór de nieuwe workers of scheduler starten. De migratie `2026_12_26_140941_create_football_data_center_tables.php` voegt tabellen toe zonder historische punten, voorspellingen of klassementen te herberekenen.
2. Voer na goedkeuring `php artisan migrate` uit, herbouw de configuratie volgens de bestaande releaseprocedure en herstart de workers. Start een bewaakte worker met `php artisan queue:work football --queue=football --timeout=900 --tries=1`. De job heeft een eigen timeout van 900 seconden. Gebruik een gedeelde klok en laat de scheduler elke minuut draaien.
3. Bezoek als bevoegde beheerder `/control-panel/football-data-center`. De monitor leest om de twintig seconden lokale gegevens. De veertiendaagse grafiek telt echte pogingen. Cachehits tellen apart. Projectie extrapoleert het laatste uur tot het einde van de dag. Een piek of een leeg uur kan de schatting vertekenen. Vergelijk met de actuele headers en hun observatietijd. Een gezamenlijke call heeft geen fictieve verdeling over competities.
4. Tot de eerste opslag blijven de bestaande instellingen gelden. Voorbeeldwaarden zijn `API_FOOTBALL_COMPETITIONS=39:2026,140:2026`, `ML_FOOTBALL_COMPETITIONS=39:2022`, `API_FOOTBALL_DAILY_LIMIT=7500` en `FOOTBALL_SYNC_REQUESTS_PER_MINUTE=60`. Controleer de seizoenen lokaal. Profielen zijn 100, 7.500, 75.000 en 150.000. Een profiel wijzigt het abonnement niet. Na opslag bepaalt de database de selectie. Een lege actieve lijst schakelt de selectie uit.
5. Bij ontbrekende metadata kan een operator na toestemming `php artisan app:add-leagues` uitvoeren. Deze opdracht kan externe requests doen. Controleer voor opslag actieve en historische paren, de dekking en de intervallen. Nul schakelt een type uit. Minimumintervallen in minuten zijn kalender 1.440, live en events 1, standen en voorspellingen 60, statistieken 5, opstellingen en spelers 15, blessures en odds 360. Een minimuminterval verplicht geen request. Wedstrijdstatus, scheduler en quota blijven bepalend.
6. Automatische overgang is opt-in. Alleen een gestart, actueel volgend seizoen met metadata van maximaal 31 dagen oud en zonder archiefconflict wordt toegevoegd. Controleer het auditlog en deactiveer het vorige seizoen wanneer het afgehandeld is.
7. Plan per historisch paar, controleer aantallen en capaciteit en bevestig expliciet. Pauzeren of annuleren bewaart checkpoints. Een lopend request kan nog afronden. Hervat uitgesteld werk na herstel. Bij een abrupt gestopte worker eerst de worker en lock controleren, dan pauzeren en hervatten. Bij rollback eerst planner en worker stoppen en de toegevoegde bewijs- en importtabellen behouden.

Lokale controles voor een voorbeeldpaar dat buiten de actieve selectie valt en in het archief is toegelaten

```bash
php artisan football:api-status
php artisan football:sync predictions --dry-run
php artisan ml:data plan --league=39 --season=2022
php artisan ml:data import --league=39 --season=2022 --dry-run
```

Alternatief voor een afzonderlijk goedgekeurde basisimport via CLI. De eerste opdracht kan echte requests doen. Voer deze niet tegelijk met een beheerjob voor hetzelfde paar uit.

```bash
php artisan ml:data import --league=39 --season=2022
php artisan ml:data audit --league=39 --season=2022
```

## Modelvergelijking

De scheduler beoordeelt externe voorspellingen op minuut 10, 25, 40 en 55. Normale verversing gebeurt na 72, 48 of 24 uur afhankelijk van de resterende tijd, met een extra kans rond 24 uur vóór de aftrap bij voldoende capaciteit. De lokale Poisson-publicatie draait onafhankelijk. De bestaande API-rij blijft de actuele weergave. De oorspronkelijke voorspelling en latere waarnemingen staan apart met UTC-tijd, identiteit en checksum. Een cachehit krijgt geen nieuw meettijdstip.

Per lokale modelversie kiest de vergelijking per tegenmodel de recentste geldige waarneming uit het uur tot en met de lokale publicatie. Alleen gelijk gebleven wedstrijden met controleerbare publicatie, aftrap en eindscore tellen. Vergelijk accuracy, Brier-score, log loss en kalibratiefout binnen dezelfde gepaarde steekproef per competitie en seizoen. De onderlinge steekproeven kunnen verschillen. Er is geen terugvulling uit oude overschreven API-rijen.

Voor toekomstige ML- en ensembleversies is er `ForecastHistory::recordShadow`. Deze koppeling vereist echte vooraf beschikbare voorspellingen. Er is geen nieuw model getraind of geactiveerd. Test later een eenvoudig gewogen gemiddelde op chronologische validatievensters, bevries de gewichten en beoordeel op ongeziene wedstrijden met dezelfde voorspeltijd. Rapporteer dekking, steekproefomvang en onzekerheid per competitie. Behoud Poisson bij uitval.

## Verificatie en vervolg

- SQLite en MySQL 8.4.2 slaagden elk voor 705 tests met 16.769 assertions. Daarvan dekken 30 tests het Data Center. Aparte procesproeven op beide engines lieten precies één worker het laatste minuutslot reserveren.
- 108 Python-tests slaagden. Pint, TypeScript, ESLint, Prettier en de Vite-build slaagden. Vite waarschuwt voor grote bundels. Chrome-controle op 375 en 1.440 pixels omvatte de vijf tabbladen met een geïsoleerd testaccount.
- Controleer bij de pilot pieken per minuut, werkelijke pagina-aantallen en hoeveel voorspellingen de gepaarde tijdsgrens halen. Stel een bewaartermijn voor het requestlog vast en meet databasegroei vóór opschaling. Controleer ook een volledige seizoenimport op staging na toestemming. Geen echte storingsproef bij de provider uitgevoerd.

## Voorstel voor afzonderlijke commits

Controleer per bestand de diff op eerdere pilot- en P0-wijzigingen en selecteer alleen de relevante wijzigingen. De onderstaande paden met accolades groeperen bestanden in dezelfde map.

1. **Bewaak het voetbalquotum en registreer HTTP-pogingen** — `database/migrations/2026_12_26_140941_create_football_data_center_tables.php`, `config/api-football.php`, `app/Services/Apis/{ApiPriority,ApiQuota,FootballApiBudget,FootballApiService}.php`, `app/Console/Commands/FootballApiStatus.php`.
2. **Beheer seizoenen en bundel wedstrijdsynchronisatie** — `app/Services/Football/{DataSettings,CompetitionConfig,CompetitionSyncService,FixtureSyncService,PrematchSyncService}.php`, `app/Services/League/LeagueService.php`, `app/Services/Fixture/LiveFixtureService.php`, `app/Services/Prediction/UserPredictionService.php`, `app/Concerns/FootballApi/FixtureEndpoints.php`, `app/Console/Commands/{AddFixtureData,FootballMaintenance,SyncFootball,Concerns/InteractsWithFootballApiConfig}.php`, `app/Models/Concerns/HasFixtureSync.php`, `app/Queries/Fixture/FixtureQuery.php`, `app/Support/Competition/CompetitionContext.php`, `app/Http/Controllers/Pages/{HomeController,MatchDetailsController}.php`, `routes/console.php`.
3. **Bewaar en vergelijk voorspellingen vóór aftrap** — `app/Services/Prediction/{PredictionService,ForecastHistory,LiveModelMetrics}.php`.
4. **Maak historische verrijking hervatbaar** — `app/Services/Football/ImportManager.php`, `app/Jobs/RunFootballImport.php`, `app/Services/MachineLearning/HistoricalDataImporter.php`, `app/Console/Commands/MlData.php`.
5. **Voeg het Football Data Center toe aan Filament** — `app/Filament/Pages/FootballDataCenter.php`, `resources/views/filament/pages/{football-data-center,football-monitor}.blade.php`.
6. **Test databeheer, kosten en gelijktijdige reserveringen** — `tests/Feature/{FootballDataCenterTest,FootballMarketSyncTest,FixtureDataSchedulerTest,HistoricalMlDataTest}.php`, `tests/Integration/ConcurrentFootballBudget.php`, `.github/workflows/tests.yml`.
7. **Documenteer de pilot en verbruiksprognoses** — `README.md`, `docs/{commands,lancering,projectaudit-en-roadmap,football-data-center}.md`.
