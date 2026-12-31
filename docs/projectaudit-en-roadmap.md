# MondialIQ — projectaudit en voorstel voor de volgende releases

**P0 goedgekeurd en lokaal geïmplementeerd.** De [uitvoering en vrijgave](#p0-uitvoering-en-vrijgave) beschrijven de actuele stand. De oorspronkelijke bevindingen en regelnummers hieronder verwijzen naar de nulmeting op `00f42e6`. P1 en P2 blijven voorstellen.

De belangrijkste investering is aantoonbare eerlijkheid. Een speler moet vóór de aftrap weten wat meetelt en achteraf dezelfde uitleg terugvinden in het klassement. Een bezoeker moet kunnen nagaan welke AI-voorspelling werkelijk vooraf gepubliceerd werd. Beide beloften zijn nu op enkele paden onvoldoende geborgd.

## Onderzoeksbasis

De inventaris omvat 1.050 gevolgde bestanden, waaronder 314 onder app, 386 onder resources, 62 onder database, 83 onder tests, 32 onder ml en 23 onder docs. De inhoudelijke review volgt geselecteerde ketens van route of scheduler via opslag tot presentatie en tests. Dit is geen regel-voor-regelcontrole van alle bestanden.

De richting is verspreid over [README](../README.md), [productontwerp](frontend/DESIGN.md), [UX-review](frontend/REDESIGN-REVIEW.md), [toegang](frontend/AUTH-REVIEW.md), [commands](commands.md), de rapporten over [competities](football-multicompetition-report.md) en [marktdata](football-market-sync-report.md) en de [ML-datapipeline](ml/ml-historical-data-pipeline.md) en [evaluatie](ml/ml-walk-forward-evaluation.md). Ik vond geen afzonderlijke actuele productroadmap in Git. Oude audits beschrijven deels al opgeloste problemen. De huidige implementatie en tests wegen daarom zwaarder bij de prioritering.

De bestaande koers is wedstrijden → AI-verwachting → competitie → gemeten prestaties. Social ondersteunt terugkeer via groepen. Ik stel voor die volgorde te behouden, de belofte rond resultaten controleerbaar te maken en commerciële keuzes pas te nemen na gebruiksmetingen.

## Wat behouden blijft

- Laravel met Inertia en React is een passende modulaire monoliet. Form Requests, policies, gerichte resources, Wayfinder, unieke sleutels en bestaande services geven voldoende aanknopingspunten voor lokale verbeteringen. Geen onderbouwde reden voor microservices of een frontendherschrijving.
- De centrale voetbalclient combineert lokale selectie, batching, quota, cache, locks en begrensde retries. De scheduler heeft overlapbescherming. De optionele football-queue heeft een langere retrytermijn dan de batchtimeout. Behoud dit en meet eerst de werkelijke achterstand.
- Behoud lidmaatschapsvalidatie, throttling, de beperkte gedeelde Inertia-gebruikersvelden en de rol- en 2FA-controle voor het adminpaneel. De sociale login heeft al een 2FA-stap.
- Behoud de scheiding tussen online AI-generatie en offline Python-ML. Bewaar de chronologische folds, expliciete beschikbaarheidsregels, baselines, afzonderlijke calibratie, testisolatie en weigering van evaluatiemodellen bij inference. Behoud ook de expliciete voorbeeldlabels op de homepage.

## Bevindingen met bewijs

### A — Eén voorspelling kan verschillende spelregels krijgen

De [scorevelden](../resources/js/components/matches/prediction/prediction-score-fields.tsx#L29) noemen een score optioneel. De [gids](../resources/js/pages/scoring-guide.tsx#L25) noemt acht punten voor de juiste uitkomst. De [validator](../app/Http/Requests/Predictions/StoreMatchPredictionRequest.php) accepteert ook één los scoreveld. [Globale scoring](../app/Services/Prediction/UserPredictionScoringService.php#L77) kent zonder volledig scorepaar nul toe, expliciet gedekt door [deze test](../tests/Feature/ValidatePredictionsCommandTest.php#L100).

Het [saved-event](../app/Models/Prediction.php#L49) start groepsscoring. Bij een ontbrekende score geeft de service nul door, maar [aangepaste regels](../app/Services/Prediction/UserPredictionScoringService.php#L163) berekenen de score opnieuw met integercasts. Twee nulls worden 0–0. Bij een echte 0–0 kan een speler die alleen thuiswinst koos zo de exacte groepsscore krijgen. Dit volgt uit de code en verdient een regressietest vóór herstel.

[Scoreboard](../app/Models/Scoreboard.php#L46) gebruikt standaard 10 punten als grens voor perfect, terwijl de [globale formule](../app/Services/Prediction/PredictionScoreService.php#L112) maximaal 20 geeft. Bij voorspeld 2–1 en werkelijk 3–2 leveren uitkomst en doelsaldo samen 12 op. Ook bonussen kunnen een drempel passeren. Een perfecte score is vast te stellen door de twee scoreparen te vergelijken. De tiebreak telt bovendien alle gebruikersvoorspellingen, inclusief nog openstaande, terwijl de groepsom alleen toegekende groepspunten gebruikt.

**Voorstel** Geef een juiste 1X2-keuze de uitkomstpunten van het toepasselijke reglement. Vereis beide scorevelden of geen van beide. Reserveer scorebonussen voor complete scores. Gebruik toegekende groepsvoorspellingen voor de tiebreak. Bewaar de regelversie bij toekenning. Bereken eerst in een alleen-lezen vergelijking welke bestaande standen zouden veranderen. Voor historische herberekening is een afzonderlijk besluit nodig.

### B — Vooraf publiceren en achteraf meten

[AI-batch](../app/Console/Commands/GenerateAiPredictions.php#L23) vergelijkt Brusselse klokwaarden met UTC uit [app-configuratie](../config/app.php#L68). Bij een zomeraftrap om 20.00 uur in Brussel kan de wedstrijd om 20.30 uur nog door de tijdselectie komen. Er is geen expliciet statusfilter. Ook het [individuele command](../app/Console/Commands/GenerateAiPrediction.php#L39) roept dezelfde [schrijfservice](../app/Services/Prediction/AiPredictionService.php#L22) aan. Die kan via updateOrCreate bestaande inhoud vervangen. [AI Performance](../app/Services/Prediction/AiRankingService.php#L174) vergelijkt de oorspronkelijke created_at met kickoff. Een late wijziging kan daardoor als vooraf gedane voorspelling meetellen. Er is geen bewijs dat dit werkelijk gebeurde.

Leg één definitie van kickoff en toegestane status vast voor menselijke en AI-keuzes. Controleer die opnieuw na een trage externe call, vlak voor opslag. Bevries de gepubliceerde versie bij de aftrap en koppel metingen aan die versie. Bewaar publicatiemoment, bron, model- en promptversie. Behandel oude records met onduidelijke herkomst apart. Migreer historische klokwaarden pas na vergelijking met bekende providertimestamps, inclusief beide zomeruurwissels.

### C — Identiteit, privacy en levenscyclus

De [sociale callback](../app/Http/Controllers/Socialite/CallbackController.php#L81) zoekt eerst op provider-ID, valt terug op e-mail en schrijft providerkoppeling en verificatietijd vóór afronding van 2FA. Een gelijk e-mailadres alleen is een zwakke basis voor automatische koppeling. [Tests](../tests/Feature/Auth/SocialiteCallbackTest.php#L59) verwachten deze koppeling. Documenteer providerbewijs per aanbieder, gebruik stabiele provideridentiteit en vraag bij bestaande accounts expliciete bevestiging vanuit een geauthenticeerde sessie. Zie ook [Google over stabiele gebruikersidentiteit](https://developers.google.com/identity/openid-connect/openid-connect). Geen aangetoond misbruik of live OAuth-test.

[Settings](../routes/settings.php#L23) noemt verified, maar [User](../app/Models/User.php#L24) implementeert MustVerifyEmail niet. De geïnstalleerde middleware vereist dan geen e-mailverificatie. [SSO-verwijdering](../app/Http/Requests/Settings/ProfileDeleteRequest.php) vraagt zonder lokaal wachtwoord geen extra bewijs. De [test](../tests/Feature/Settings/ProfileUpdateTest.php#L165) bevestigt dit. Kies recente herauthenticatie voor gevoelige acties en voorzie herstel voor bestaande SSO-gebruikers. E-mailverificatie en recente authenticatie hebben verschillende doelen.

Bij accountverwijdering kan [owner_id leeg worden](../database/migrations/2026_05_19_000000_add_owner_id_to_scoreboards_table.php#L15). Het [verwijderpad](../app/Http/Controllers/Settings/DeleteAccountController.php) toont geen overdracht of opruiming van geüploade avatars. Bij [vervangen](../app/Http/Controllers/Settings/UpdateAccountController.php#L21) verdwijnt het oude bestand vóór succesvolle opslag. Controleer ook de afwijkende diskkeuze bij het genereren van avatar-URL's.

[Profieltotalen](../app/Http/Controllers/Pages/UserPredictionsController.php#L50) tellen privékeuzes mee, de lijst filtert ze. [Groepsinzage](../app/Http/Controllers/Leagues/ShowLeagueMemberPredictionsController.php#L61) gebruikt een aparte toestemming. Leg precies uit wat privé betekent. Mijn voorkeur is dat publieke profieltotalen dezelfde selectie volgen als de lijst, met een afzonderlijk expliciet beleid voor klassementen. Controleer ook het [noscript-meetpunt](../resources/views/app.blade.php#L33) en uitnodigingslinks op onbedoelde gegevensoverdracht. Het script heeft een toestemmingsoptie. De feitelijke netwerkstromen zijn niet gemeten.

### D — Eén kalender voor sync, UI en archief

[CompetitionConfig](../app/Services/Football/CompetitionConfig.php) ondersteunt exacte paren. [CompetitionContext](../app/Support/Competition/CompetitionContext.php) kiest alle leagues met één legacyseizoen en [FixtureQuery](../app/Queries/Fixture/FixtureQuery.php#L46) filtert daarop. Een gesynchroniseerde competitie met een ander seizoen kan uit de lijst vallen. Een archiefcompetitie in hetzelfde jaar kan er juist in komen. Maak expliciet welke paren live, zichtbaar en alleen voor analyse zijn. Hergebruik de bestaande configuratie en test twee verschillende seizoenen tegelijk.

[Live polling](../resources/js/hooks/use-live-fixtures-polling.ts#L31) pauzeert terecht bij verborgen tabs. De [lijst](../resources/js/components/matches/match-list.tsx#L13) en [details](../resources/js/pages/match-details.tsx#L21) activeren polling op de initiële livestatus. De [service](../app/Services/Fixture/LiveFixtureService.php#L30) retourneert uitsluitend lopende wedstrijden. Een open scherm kan de eerste aftrap missen en verdwijnen uit de feed levert geen eindstand. Ververs gericht rond de aftrap en bij verdwijnen of terugkeer, met status en laatste betrouwbare update zichtbaar. Gebruik de lokale database.

### E — Integriteit bij fouten en gelijktijdigheid

[UserPredictionService](../app/Services/Prediction/UserPredictionService.php#L13) slaat keuze en boost apart op. De resterende boosts worden eerder in de request gecontroleerd. De unieke sleutel beschermt één keuze per wedstrijd, maar begrenst geen twee gelijktijdige boosts bij verschillende wedstrijden. Een bewerking leest bovendien de huidige standaardzichtbaarheid opnieuw. Behoud de bestaande zichtbaarheid tenzij iemand die bewust verandert. Controleer lidmaatschap, kickoff en boostbudget binnen dezelfde transactie met een vaste lockvolgorde.

[Validatie achteraf](../app/Console/Commands/ValidatePredictions.php#L82) selecteert wedstrijden met open gebruikersvoorspellingen. Een wedstrijd met alleen een open AI-keuze valt buiten die herstelroute. Een storing na globale toekenning en vóór groepsopslag kan bij dit command buiten de volgende selectie vallen. Maak toekenning per keuze atomisch en voeg een controle op ontbrekende groepsregels toe. Vermijd een nieuwe eventbus. Leg expliciet vast of toetreden na kickoff en wijzigingen van spelregels invloed hebben op al gespeelde wedstrijden.

### F — Historische import en ML

De [importer](../app/Services/MachineLearning/HistoricalDataImporter.php#L54) controleert na voltooiing of de verwachte IDs bestaan. Dat zegt weinig over gewijzigde scores, status of teams. Bij hervatten wordt de checksum wel gecontroleerd. Het [plan](../app/Console/Commands/MlData.php) rapporteert verschillen in IDs. De [export](../app/Services/MachineLearning/FixtureDatasetExporter.php) omvat alle lokale rijen en vermeldt batches, ook onvoltooide. Daardoor kunnen gedeeltelijk verwerkte seizoenen in een historische analyse belanden. De manifestlijst bewijst geen herkomst per rij. De bestaande controles op labelbeschikbaarheid blijven zinvol, maar toetsen een andere eigenschap.

De historische writer roept [FixtureService](../app/Services/Fixture/FixtureService.php) aan, inclusief puntentoekenning. Bij overlap met actuele wedstrijden kan een archiefimport daardoor gebruikerspunten beïnvloeden. Het [contract](../app/Services/MachineLearning/HistoricalFixtureContract.php) accepteert bij niet-FT ontbrekende fulltimewaarden, terwijl de importer rechtstreeks de fulltime-sleutel leest. De [audit](../app/Services/MachineLearning/HistoricalDataAudit.php) vangt een ongeldige datum en kan die in de gatenberekening opnieuw parsen. Dek deze gevallen af vóór opschaling. Maak een expliciete historische exportselectie met resultaatvergelijking, herkomst, warmup en uitsluitingsredenen. Behoud de algemene export voor de bestaande workflow.

De [featurebuilder](../ml/features.py#L70) doorloopt de fixtureverzameling per doelwedstrijd. [Elo](../ml/football_context.py#L28) sorteert en verwerkt eerdere resultaten opnieuw. [Evaluatie](../ml/evaluate.py#L253) maakt per ablation een kolomselectie in geheugen. Meet rekentijd en piekgeheugen op 1, 5 en 20 synthetische seizoenen. Bouw pas bij gemeten noodzaak een chronologische index met gelijke kickoffgroepen. Vergelijk elke feature en bron-ID met de huidige referentie. Behoud de vieruursbuffer en de aparte standard-, demo- en historische regels.

### G — Schaal, beheer en kwaliteit

- [Competities](../app/Http/Controllers/Pages/CompetitionsController.php) hebben paginering, maar de samenvatting vraagt per competitie seizoen, teams, komende wedstrijden en ronde op. De fallback laadt alle teamparen van een seizoen. [LeaderboardService](../app/Services/League/LeaderboardService.php#L18) haalt de globale lijst volledig op en berekent ook per groep gegevens. [LeagueShowService](../app/Services/League/LeagueShowService.php#L115) haalt historie vóór groepering op. Meet queryaantal, p95, geheugen en responsgrootte. Begin met gegroepeerde aggregaties en begrensde lijsten. Bewaak gelijke plaatsen en de eigen positie over paginagrenzen.
- De [AI-batch](../app/Console/Commands/GenerateAiPredictions.php) verwerkt alles sequentieel. Een fout kan de rest overslaan. De quota van API-Football begrenzen geen taalmodelkosten. Meet kosten per gepubliceerde verwachting, achterstand tot kickoff, mislukte antwoorden en dekkingsgraad. Introduceer begrensde taken per wedstrijd zodra de publicatievoorwaarden uit B afdwingbaar zijn.
- De [lintworkflow](../.github/workflows/lint.yml) voert schrijvende formatters uit en vraagt schrijfrechten terwijl de commitstap uitstaat. De [testworkflow](../.github/workflows/tests.yml) bouwt assets en draait Pest. Er is geen expliciete TypeScript- of Python-controle in deze workflows. Gebruik de bestaande check-scripts, npm ci, minimale rechten en een aparte Python-job. Zie [GitHub-richtlijnen voor Actions](https://docs.github.com/en/actions/security-for-github-actions/security-guides/security-hardening-for-github-actions).
- SQLite in geheugen en synchrone queues in [phpunit.xml](../phpunit.xml) houden de tests snel. Vul dit aan met een kleine MySQL-integratieset voor locks, JSON, foreign keys en hervatten. Test een workeronderbreking en herstel van een backup in een geïsoleerde omgeving. Controleer gedeelde locks en quota bij meerdere workers. Houd een handmatig terugvalpad voor uitgestelde synchronisatie.

### H — Eerste bezoek, terugkeer en verdienmodel

De [homepage](../resources/js/pages/home.tsx) toont een vast seizoen, 13 competities, dagelijkse updates en xG. Het [voorbeeldrapport](../resources/js/components/home/accuracy-section.tsx#L51) is correct gelabeld als demo. De ruimere tekst suggereert dekking van iedere wedstrijd. De meetcode sluit terecht bepaalde records uit. Laat per actieve competitie zien hoeveel wedstrijden gepland, vooraf voorspeld, afgerond en beoordeelbaar zijn. Geef per percentage periode en noemer. Behandel confidence en winstkans afzonderlijk. De actieve online AI en de offline ML-experimenten hebben verschillende bronnen.

Beide primaire knoppen leiden naar beschermde pagina's. Na [login](../app/Http/Responses/LoginResponse.php), registratie, 2FA of sociale login wordt de oorspronkelijke bestemming gewist. De vaste dashboardkeuze was bewust, maar kost context bij een uitnodiging of specifieke wedstrijd. Herstel alleen bekende interne bestemmingen met geldige parameters na voltooide authenticatie. Houd dashboard als terugval. Toon vóór aanmelding één controleerbaar afgerond voorbeeld als de datalicentie dat toelaat.

Maak eerst de reis wedstrijd → voorspellen → resultaat → terugkeer volledig Nederlandstalig, inclusief serverfouten, groepstoetreding en puntengids. Controleer mobiel toetsenbord, focus na fouten, leesbare kanslabels, schermlezerfeedback bij opslag en herstel van invoer bij vertraging. De huidige UX-beoordeling is gebaseerd op broncode en eerdere verslagen. Visuele en toegankelijkheidscontrole van deze revisie staan open.

**Commerciële hypothese** Een transparant wedstrijdarchief bouwt vertrouwen op. Een vriendengroep geeft een reden om de volgende speelronde terug te keren. Meet eerst de verhouding tussen unieke bezoekers die een wedstrijd openen, een keuze opslaan en later de uitslag bekijken. Vergelijk terugkeer na zeven dagen voor groepen en individuele spelers met vergelijkbare activiteit. Zelfselectie maakt dit een indicatie. Test daarna één aanbod voor organisatoren, bijvoorbeeld een begeleide bedrijfspoule met eigen branding. Vraag vooraf naar betalingsbereidheid en controleer distributierechten, supportlast en brutomarge na data- en AI-kosten. Stel betaalinfrastructuur en nieuwe abonnementen uit totdat een pilot herhaald gebruik en betaalintentie laat zien.

## Geprioriteerde roadmap

P0 gaat vóór uitbreiding van bereik of resultaatclaims. P1 volgt in kleine releases. P2 vereist metingen. Binnen elke prioriteit is de volgorde een voorstel. De risico's hieronder zijn risico's van de voorgestelde wijziging.

| Volgorde | Verbetering en motivatie                                                 | Verwachte impact                           | Risico en beheersing                                                            | Afhankelijkheden                                             | Klaar wanneer                                                                                                                                                      |
| -------- | ------------------------------------------------------------------------ | ------------------------------------------ | ------------------------------------------------------------------------------- | ------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| P0.1     | A en E. Maak punten, perfecte scores en tiebreaks eenduidig              | Zeer hoog voor eerlijke groepen            | Bestaande standen kunnen verschuiven. Versies en voorafgaande vergelijking      | Besluit over uitkomstpunten, historie en groepsregels        | Gids, preview en toekenning stemmen overeen bij geen, halve en volledige score, custom regels en boosts                                                            |
| P0.2     | B. Bevries vooraf gepubliceerde AI-keuzes en centraliseer de aftrapgrens | Zeer hoog voor geloofwaardigheid en kosten | Legitieme verplaatsingen kunnen blokkeren. Bewaar origineel en reden            | Tijdzonecontrole en beleid bij verplaatsing                  | Vlak vóór, exact op en na kickoff, inclusief trage antwoorden en geforceerde runs, blijft de meetversie correct                                                    |
| P0.3     | C. Bevestig accountkoppeling en gevoelige acties                         | Hoog voor accountbescherming               | Bestaande SSO-gebruikers kunnen vastlopen. Bied herstel en gefaseerde invoering | Providercontracten en herstelpad                             | Geen blijvende koppeling bij geannuleerde 2FA, ontbrekende identiteit of onbevestigde e-mailmatch                                                                  |
| P0.4     | E. Maak opslaan en puntentoekenning atomisch                             | Hoog voor wedstrijdintegriteit             | Lockvertraging rond aftrap. Korte transacties en vaste volgorde                 | P0.1, gedeelde tijdgrens, MySQL-testomgeving                 | Twee gelijktijdige laatste boosts leveren maximaal één toekenning op. Herstart herstelt ontbrekende punten zonder dubbeltelling                                    |
| P0.5     | F. Scheid historische data en actuele spelacties vóór bulkimport         | Hoog voor data en ranglijsten              | Te strikte selectie verliest warmup. Rapporteer uitgesloten rijen               | Scheiding van zichtbare en historische paren, manifestbeleid | Een afgebroken import levert geen ongemarkeerde historische dataset of gewijzigde gebruikerspunten. Scoreafwijking bij gelijk ID wordt gemeld                      |
| P1.1     | G. Laat CI de huidige kwaliteitsregels afdwingen                         | Hoog voor iedere volgende release          | Langere runs. Parallelle jobs en beperkte integratieset                         | Kan direct naast P0 beginnen                                 | Een bewuste type-, format- of Pythonfout laat de juiste job falen. Workflow hoeft geen broncode te schrijven                                                       |
| P1.2     | D. Eén competitieselectie en betrouwbare liveovergangen                  | Hoog voor wedstrijddagen                   | Meer polling. Alleen rond relevante wedstrijden en zichtbare tabs               | Paarselectie uit P0.5 en kickoff uit P0.2                    | Twee seizoenen kloppen in sync, lijst en detail. NS → live → FT verschijnt zonder handmatig verversen                                                              |
| P1.3     | C. Regel privébereik, eigenaarschap en avataropslag                      | Hoog voor vertrouwen en support            | Verwachtingen van bestaande leden. Leg gevolgen vooraf uit                      | Besluit over publieke totalen, groepen en overdracht         | Eigenaar, lid, buitenstaander en privéaccount zien per scherm dezelfde toegestane gegevens. Geen verweesde groep of upload na verwijdering                         |
| P1.4     | H. Herstel bestemming, lokaliseer kernreis en toon feitelijke dekking    | Hoog voor activatie                        | Extra frictie en verouderde claims. Gebruik veilige terugval en lege toestanden | P0.2, P0.3, P1.2                                             | Gast opent uitnodiging of wedstrijd en komt na login terug. Mobiel en toetsenbord doorlopen de volledige reis                                                      |
| P1.5     | G. Meet betrouwbaarheid, kosten en herstel                               | Hoog voor beschikbaarheid en marge         | Meetkosten en persoonsgegevens in logs. Gebruik minimale aggregaten             | Definities voor versheid, dekking en budget                  | Storing, quota-uitstel, vastgelopen worker en ontbrekende AI-output zijn afzonderlijk zichtbaar en herstel is geoefend                                             |
| P2.1     | F en G. Optimaliseer alleen gemeten knelpunten                           | Middel tot hoog bij groei                  | Andere rangorde of featurewaarden. Vergelijk met referentie                     | P1.5 en representatieve testdata                             | Querygroei, p95 en geheugen zijn vóór en na gemeten met identieke resultaten                                                                                       |
| P2.2     | F en H. Beoordeel echte ML-meerwaarde                                    | Onzeker, potentieel hoog                   | Selectieoptimisme. Leg perioden en vergelijkingen vooraf vast                   | P0.5, gecontroleerde historische dekking en warmup           | Vergelijk dezelfde targets met eenvoudige baselines op log loss, Brier en calibratie. Beoordeel daarna één gereserveerde test en toekomstige schaduwvoorspellingen |
| P2.3     | H. Valideer een betaalde organisatorenpilot                              | Onzekere omzetkans                         | Afleiding van kernproduct. Beperk tot één aanbod                                | P1.3–P1.5, distributierechten en kostprijs                   | Herhaald gebruik, betalingsbereidheid en marge zijn vastgelegd vóór een betaalbesluit                                                                              |

## Verificatie en grenzen

Op deze revisie slaagden 645 Laravel-tests met 16.320 assertions en 106 Python-tests. Joblib viel op Windows terug op logische cores. Ook npm run types:check, lint:check en format:check slaagden. De suites bewaken onder meer lidmaatschap, quota, scorevalidatie, importhervatting en chronologische ML-splits. Een geslaagde test kan een betwistbare regel vastleggen, zoals nul punten zonder score.

De acceptatiecriteria hierboven vormen de aanvullende testagenda. Prioriteit voor regressies rond 0–0 en aangepaste regels, gelijktijdigheid, late AI-antwoorden, accountkoppeling vóór 2FA, verschillende seizoenen, gedeeltelijke imports en liveovergangen. De voorbeelden zijn afgeleid uit de code tenzij een bestaande test is genoemd. Er is geen productiedataonderzoek, externe login, providerimport, echte training, browsercontrole, belastingstest, dependency-advisoryscan of beoordeling van commerciële contracten uitgevoerd. Er zijn geen gemeten conversie-, omzet- of capaciteitsclaims.

**Besluit** P0 goedgekeurd. Geen toestemming voor omzetting van bestaande standen, herberekening, bulkimport of deployment.

## P0 uitvoering en vrijgave

**Status op 26 december 2026** Alle vijf onderdelen zijn lokaal geïmplementeerd en getest. De nulmeting blijft hierboven staan als historische context. De vrijgave en een eventuele omzetting van oude groepen zijn aparte besluiten.

| Onderdeel | Herbevestigde oorzaak | Besluit en effect | Bewijs |
| --- | --- | --- | --- |
| P0.1 | Ontbrekende scores werden als nul geïnterpreteerd. Instellingen en berekening hadden verschillende standaardwaarden. Een puntendrempel telde ook bijna juiste scores als perfect. | Eén uitkomst zonder score krijgt standaard 8 bij juist antwoord. Een half paar faalt bij invoer. Een oud onvolledig paar kan alleen uitkomstpunten krijgen. Volledige scores volgen de bestaande formule met maximum 20, groepsinstellingen kunnen afwijken. Alleen een geldige boost bij juiste uitkomst en voldoende vertrouwen geeft de ingestelde bonus bovenop de basis. | ScoreboardScoringTest, ValidatePredictionsCommandTest, FriendsLeagueFlowTest |
| P0.2 | UTC en Brusselse kloktijd liepen door elkaar. Een bestaande AI-rij kon worden overschreven met behoud van aanmaakdatum. | Alleen NS of de oude combinatie zonder korte status met Not Started, strikt vóór Brusselse aftrap. Eerste publicatie blijft staan, ook bij force. Na de externe call volgen herlezing onder lock, controle van identiteit en aftrap en een laatste tijdcontrole na opslag binnen de transactie. Bron, model, hashes van instructies, input en inhoud, teams en tijden blijven bewaard. | AiPredictionServiceTest, GenerateAiPredictionCommandTest, LeaderboardsPageTest |
| P0.3 | Een e-mailmatch schreef identiteit vóór afronding van 2FA. De verified-middleware miste het modelcontract. | Bestaande koppelingen gebruiken provider en stabiel ID. Een geverifieerde Google-match kan tien minuten in de sessie wachten op lokale login, eventuele 2FA, geverifieerd lokaal adres, expliciete keuze en huidig wachtwoord. Facebook koppelt geen bestaande accounts via mail. Nieuwe Facebook-accounts verifiëren lokaal. | SocialiteCallbackTest, ProfileUpdateTest, bestaande Fortify-tests |
| P0.4 | Quota werden buiten de schrijfactie gelezen. Een mislukte groepsopslag kon achterblijven bij de globale toekenning. | Voorspelling en boost delen één transactie. Wedstrijd, gebruiker, keuze, groep en lidmaatschap worden opnieuw gecontroleerd. De gebruikerslock serialiseert ook keuzes voor verschillende wedstrijden. De bestaande unieke sleutels op gebruiker/wedstrijd en groep/keuze blijven gelden. SQLite reserveert de schrijver bij transactiestart met maximaal vijf seconden wachttijd. | ConcurrentBoost.php, onderbroken groepsopslag, herstart en dubbele herstelpoging |
| P0.5 | Alleen ID’s werden gecontroleerd. De archiefwriter kon spelpunten activeren en de algemene export nam deelimports mee. | Het zichtbare seizoen en actieve synchronisatieparen zijn geblokkeerd voor archiefimport. Bestaande voorspellingen blokkeren de betreffende archiefschrijfopdracht. De writer slaat scoring over. Afronding, hergebruik, audit en expliciete export toetsen voortgang, checksum, identiteit, teams, aftrap, status en scores. | HistoricalMlDataTest, FixtureServiceTest, Python-suite |

### Spelregels en historische bescherming

- De migratie voegt alleen nullable bewijsvelden en een groepsversie toe. Bestaande groepen behouden v1 met hun oude tiebreak en perfectdrempel. Nieuwe groepen gebruiken v2 met alleen toegekende groepskeuzes bij gelijke punten. Perfect betekent een exact scorepaar op het moment van toekenning. Een latere scorecorrectie verandert dat bewijs niet. MySQL-puntsommen worden als gehele getallen teruggegeven.
- De nieuwe scoreformule geldt bij volgende toekenningen, ook voor nog open keuzes. Bestaande expliciete regels blijven staan. Groepen zonder eigen regels tonen voortaan de effectieve standaard 20/8/4/3/3 plus 2 voor het juiste doelpuntentotaal. Bij toetreding vanaf de aftrap vervalt deelname voor die wedstrijd. Bij ontbrekende oude toetredingsdatum geldt huidig lidmaatschap. Regels en lidmaatschap worden bij eerste toekenning vastgelegd. Wijzigingen tussen aftrap en eerste toekenning kunnen dus meetellen.
- De reguliere opdracht `predictions:validate` herstelt uitsluitend ontbrekende of nog niet toegekende groepsregels uit een opgeslagen verdeling. Zij scoort daarnaast nog open keuzes. Gebruik die opdracht nooit als alleen-lezen controle. Oude toekenningen zonder bewijs worden niet gereconstrueerd. Er is geen historische herberekening uitgevoerd.
- AI Performance beoordeelt de eerste openbare keuze. Ontbrekend of afwijkend bewijs, verplaatste aftrap en te late aanmaak leveren geen meetresultaat op. Het aantal beoordeelde wedstrijden kan dalen. Oude gegevens blijven bewaard. De inhoudshash detecteert afwijkingen bij beoordeling. Iemand met onbeperkte SQL-rechten kan ook het bewijs vervangen. Beperk daarom databasebeheer en bewaar onafhankelijke back-ups. Filament beperkt handmatige creatie, wijziging en verwijdering van voorspellingen en beschermt wedstrijden met voorspellingen tegen individuele en bulkverwijdering.

### Accountbeveiliging

Adreswijziging vraagt het huidige wachtwoord en herstart verificatie. Verwijderen vraagt server-side DELETE en een wachtwoord of bij SSO een achtcijferige code op het geverifieerde adres. De sessie bevat de hash, gebruiker, e-mail en vervaltijd van vijf minuten. Na een invoerpoging met geldig formaat is een nieuwe code nodig. Elke gevoelige actie heeft een eigen verzoeklimiet. Bestaande SSO-gebruikers melden aan met hun gekoppelde provider en kunnen vanuit het profiel opnieuw een verificatiemail aanvragen. Bij ontbrekende provideridentiteit geldt lokaal wachtwoordherstel of gecontroleerd handmatig herstel. Automatisch opnieuw koppelen blijft uitgesloten.

De keuzes volgen [Google over de stabiele identiteit](https://developers.google.com/identity/openid-connect/openid-connect) en [OWASP over herauthenticatie](https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html).

### Controle en zelfreview

| Controle | Resultaat |
| --- | --- |
| Volledige Laravel-suite op SQLite in geheugen | 662 geslaagd, 16.432 assertions |
| Volledige Laravel-suite op aparte MySQL 8.4-testdatabase | 662 geslaagd, 16.432 assertions |
| Twee PHP-processen met één boost en twee wedstrijden op gedeelde SQLite-file en MySQL | Per database één opgeslagen keuze, één afgewezen aanvraag, één boost |
| Python ML-suite | 106 geslaagd, één joblib-waarschuwing over logische processorkernen op Windows |
| Pint, TypeScript, ESLint, Prettier, productiebuild en git diff --check | Geslaagd |

De tweede review volgde de schrijf- en leespaden apart. Ze bracht onder meer MySQL-sommen als tekst, aannames over vaste test-ID’s, een gedeelde verzoeklimiet, te ruime herkenning van een eindstatus, handmatige beheeracties en controle van de al verwerkte rijen bij hervatten aan het licht. De regressies zijn opnieuw op beide engines uitgevoerd. Voor herhaling van de procesproef gebruikt men `php tests/Integration/ConcurrentBoost.php` met APP_ENV testing, lege DB_URL en een vooraf gemigreerde, exclusieve testdatabase met naam mondialiq_p0_ gevolgd door kleine letters of cijfers. SQLite vereist die bestandsnaam met extensie .sqlite. De proef schrijft synthetische rijen en verwijdert niets.

Geen live OAuth-aanmelding, echte mailbezorging, browsercontrole, productiegegevensvergelijking, externe voetbalimport of belastingstest. De geïsoleerde testschema’s zijn lokaal behouden. De PHP-suites gebruiken testdoubles voor externe diensten.

### Vrijgave in volgorde

1. Controleer back-up en herstel op staging. Noteer aantallen keuzes en toegekende punten per groep. Controleer de huidige mailer, ook eventuele fallbacks, op echte aflevering zonder logging van berichtinhoud. Test providercallbacks, 2FA, verificatie, herstel en verwijdering met testaccounts.
2. Pauzeer writes, scheduler en workers tijdens de overgang. Controleer `php artisan migrate:status` en voer na afzonderlijke vrijgave `php artisan migrate --force` uit voor de beoordeelde migraties. De nieuwe migratie is `2026_12_26_000001_add_prediction_evidence.php`. Vermijd een schema-rollback die bewijsvelden wist. Houd bij terugval schrijvers uitgeschakeld tot de oude versie veilig is beoordeeld.
3. Bouw de frontend met `npm run build`, vernieuw de Laravel-caches volgens de bestaande deployprocedure en herstart workers met dezelfde release. Controleer de tijdsynchronisatie en de Brusselse aftrapwaarden rond beide uurwissels.
4. Vergelijk de vastgelegde totalen en voer `php artisan predictions:compare-rankings` uit op een stabiele kopie. Met `--board=ID` beperk je de vergelijking tot één groep. De opdracht vergelijkt rangposities bij vaste punten, zonder gebruikersnamen of schrijfacties. Ze simuleert geen herberekening. Zet geen bestaande groep om zonder besluit.
5. Heropen na de controles en bewaak transactiewachttijden, verificatiefouten en uitgesloten AI-resultaten. SQLite IMMEDIATE reserveert ook bij lezende transacties een schrijver. Plan grote exports op een stabiele kopie.
6. Vóór archiefwerk blijven `ml:data plan`, quota-inspectie en audit vereist. Gebruik voor lokale export bijvoorbeeld `php artisan ml:export --kickoff-timezone=Europe/Brussels --historical=39:2022`. Selecteer opwarmseizoenen afzonderlijk met dezelfde optie. Controleer fixture-ID’s per batch, hashes, uitsluitingen en dekking. Volledige verwerking bewijst geen volledige seizoenskalender. Alle beschikbaarheidscontroles en de vieruursbuffer blijven behouden.

### Aanbevolen P1-volgorde

1. Maak beide databasejobs, de procesproef, Python en frontendcontroles verplicht in CI. Meet de duur van het herstel bij veel snapshots.
2. Centraliseer zichtbare competitieparen, tijdzones en liveovergangen. De huidige blokkering van het hele zichtbare seizoen is bewust conservatief.
3. Regel groepsoverdracht bij accountverwijdering, avataropruiming, privéstatistieken en sessieherstel. Test mobiele login en terugkeer naar uitnodigingen.
4. Toon de dekking van AI-bewijs en de reden van uitsluiting in de gebruikersinterface. Beslis apart over oude groepstiebreaks en het tijdstip waarop groepsregels definitief vaststaan.

### Bestanden per voorgestelde commit

Geen commits gemaakt. Onderstaande indeling is bedoeld voor review van de volledige release.

**Actualiseer P0-audit en uitrolinstructies**

- `README.md`
- `docs/ml/ml-historical-backtest.md`
- `docs/ml/ml-historical-data-pipeline.md`
- `docs/projectaudit-en-roadmap.md`
- `ml/README.md`

**Bevries AI-publicaties en maak scoretoekenning en boosts atomisch**

- `app/Actions/League/CalculateRankingsAction.php`
- `app/Console/Commands/CompareGroupRankings.php`
- `app/Console/Commands/GenerateAiPredictions.php`
- `app/Console/Commands/ValidatePredictions.php`
- `app/Filament/Resources/Fixtures/FixtureResource.php`
- `app/Filament/Resources/Fixtures/Pages/EditFixture.php`
- `app/Filament/Resources/Fixtures/RelationManagers/PredictionsRelationManager.php`
- `app/Filament/Resources/Fixtures/Tables/FixturesTable.php`
- `app/Http/Controllers/Leagues/ShowLeagueMemberPredictionsController.php`
- `app/Http/Controllers/Leagues/ShowLeagueMembersController.php`
- `app/Http/Controllers/Leagues/ShowLeagueSettingsController.php`
- `app/Http/Controllers/Pages/UserPredictionsController.php`
- `app/Http/Requests/Leagues/UpdateLeagueRequest.php`
- `app/Http/Requests/Predictions/StoreMatchPredictionRequest.php`
- `app/Models/Fixture.php`
- `app/Models/Prediction.php`
- `app/Models/Scoreboard.php`
- `app/Services/League/LeaderboardService.php`
- `app/Services/League/LeagueShowService.php`
- `app/Services/Prediction/AiPredictionService.php`
- `app/Services/Prediction/AiPublication.php`
- `app/Services/Prediction/AiRankingService.php`
- `app/Services/Prediction/UserPredictionScoringService.php`
- `app/Services/Prediction/UserPredictionService.php`
- `config/database.php`
- `database/migrations/2026_12_26_000001_add_prediction_evidence.php`

**Isoleer archiefimport en controleer exportmanifesten**

- `app/Console/Commands/ExportMlFixtures.php`
- `app/Console/Commands/MlData.php`
- `app/Services/Fixture/FixtureService.php`
- `app/Services/MachineLearning/FixtureDatasetExporter.php`
- `app/Services/MachineLearning/HistoricalDataAudit.php`
- `app/Services/MachineLearning/HistoricalDataImporter.php`
- `app/Services/MachineLearning/HistoricalManifest.php`

**Bevestig accountkoppeling en gevoelige acties**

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
- `bootstrap/app.php`
- `routes/settings.php`

**Verduidelijk spelregels en bevestig gevoelige profielacties**

- `resources/js/components/matches/prediction/prediction-score-fields.tsx`
- `resources/js/components/user/delete-user.tsx`
- `resources/js/components/user/update-profile-information-form.tsx`
- `resources/js/pages/scoring-guide.tsx`
- `resources/js/pages/settings/profile.tsx`

**Test scoreherstel, aftrap, identiteit en archiefisolatie**

- `tests/Feature/AiPredictionServiceTest.php`
- `tests/Feature/Auth/SocialiteCallbackTest.php`
- `tests/Feature/FriendsLeagueFlowTest.php`
- `tests/Feature/GenerateAiPredictionCommandTest.php`
- `tests/Feature/HistoricalMlDataTest.php`
- `tests/Feature/LeaderboardsPageTest.php`
- `tests/Feature/ScoreboardScoringTest.php`
- `tests/Feature/Settings/ProfileUpdateTest.php`
- `tests/Feature/ValidatePredictionsCommandTest.php`
- `tests/Integration/ConcurrentBoost.php`

## Lanceringsroadmap na P0

De oorspronkelijke prioriteiten hierboven vormen de nulmeting. Deze volgorde vervangt het eerdere voorstel. De werkboom op basis van 00f42e6 bevat de P0-wijzigingen lokaal. Bij hercontrole schrijven de oude workflows nog broncode, de scheduler plant OpenAI, de webselectie kent één seizoen en de livefeed verliest afgewerkte wedstrijden.

- **P1 vóór publieke lancering**. Maak CI alleen-lezen met twee databases, procesproeven, Python en frontend. Koppel expliciete competitieparen aan de webselectie en sluit archiefdata uit. Publiceer lokaal met versie en bewijs, meet alleen vooraf geregistreerde resultaten. Controleer privacy, monitoring en herstel op staging.
- **P2 na een stabiele pilot**. Vergroot de historische dekking uitsluitend met aantoonbare rechten. Vergelijk modellen op dezelfde tijdvensters en voer een schaduwproef uit. Meet databasewachttijden, foutpercentages, kosten per wedstrijd en terugkerende deelnemers.
- **P3 bij bewezen meerwaarde**. Extra databronnen, complexere ensembles en een eventuele organisatorenpilot krijgen pas budget na bewijs van kwaliteit, gebruik en rechten. Geen automatische promotie of betaalde integratie.

Zie [lanceringsdossier](lancering.md) voor de controles en vrijgavebeslissing.

### Stand na de lokale lanceringsronde

P1 is lokaal uitgebreid met CI, kalendercontrole, Poisson-publicatie, liveprestatiemeting, privacy en een operationele gezondheidscontrole. De MySQL-procesproef bracht een aanvullende race rond de eerste gebruikersvoorkeur aan het licht. Na correctie slaagden zestien herhaalde proeven op beide engines samen. De volledige suites halen 673 Laravel-tests met 16.537 assertions per database en 108 Python-tests.

De publieke vrijgave blijft geblokkeerd op rechten en quotum, externe CI en herstelproef, configuratie en accountflows, en een echte speeldag met monitoring. Zie [vrijgavecriteria en raming](lancering.md#7-vrijgave-en-herstel) en [voorwaarden voor een latere modelwissel](lancering.md#8-verbetercyclus). De eerdere P0-resultaten blijven de historische nulmeting.

## Football Data Center

Zie [audit, verbruik en ingebruikname](football-data-center.md). De lokale implementatie omvat quotabewaking, beheerde seizoenen, hervatbare archiefjobs en gepaarde modelmetingen. Open voor de pilot blijven een echte speeldagmeting, controle van de contractuele dekking en evaluatie van prospectief vastgelegde modelversies. Geen historische herberekening of automatische modelpromotie.
