# MondialIQ Commands

Gebruik deze lijst als snelle test-cheatsheet voor lokale data-sync, prediction context en AI predictions.

Vervang `FIXTURE_ID` door een echte lokale `fixtures.id`, bijvoorbeeld `1169`.

## Pilot met lokaal model

```bash
php artisan football:api-status
php artisan football:sync live --dry-run
php artisan predictions:publish-local --dry-run
php artisan football:health
```

Deze controles publiceren niets. De scheduler voert elke 15 minuten `predictions:publish-local` uit. De opdracht zonder `--dry-run` legt de eerste keuze definitief vast. Controleer bij uitval de aantallen per reden en het quotum. Zie [lanceringsdossier](lancering.md).

## Lokale demo-data

Vul de lokale database met herhaalbare competitie-, team-, wedstrijd-, stand-,
statistiek- en AI-demo-data:

```bash
php artisan mondialiq:demo-data
```

Voeg optioneel voorspellingen toe voor een bestaande menselijke gebruiker:

```bash
php artisan mondialiq:demo-data --user=EMAIL_OF_USER_ID
```

De opdracht werkt alleen in `local` en `testing`, gebruikt geen externe API en
verwijdert geen bestaande gebruikers- of voetbaldata.

## Prediction Context En AI

Bekijk alleen de opgeschoonde prediction context:

```bash
php artisan app:show-prediction-context FIXTURE_ID
```

Bekijk de prediction context als JSON:

```bash
php artisan app:show-prediction-context FIXTURE_ID --json
```

Bekijk de volledige AI prompt preview:

```bash
php artisan app:preview-ai-prediction-prompt FIXTURE_ID
```

Bekijk de match-context die als OpenAI `input` meegaat, zonder OpenAI-call:

```bash
php artisan app:generate-ai-prediction FIXTURE_ID --dry-run
```

Bekijk de volledige OpenAI payload-preview, inclusief vaste `instructions`:

```bash
php artisan app:generate-ai-prediction FIXTURE_ID --dry-run --show-instructions
```

Alleen na afzonderlijke toestemming voor kosten en publicatie. Dit handmatige OpenAI-commando kan het publicatieslot voor die wedstrijd innemen.

```bash
php artisan app:generate-ai-prediction FIXTURE_ID
```

## Basis Data Sync

Synchroniseer competitiegegevens en prediction context voor server/bootstrap:

```bash
php artisan app:sync-competition-data
```

Synchroniseer alles in de bestaande volgorde:

```bash
php artisan app:sync-all-data
```

Haal landen op:

```bash
php artisan app:add-countries
```

Haal leagues op:

```bash
php artisan app:add-leagues
```

Haal teams op:

```bash
php artisan app:add-teams
```

Haal coaches op:

```bash
php artisan app:add-coaches
```

Haal spelers op:

```bash
php artisan app:add-players
```

Haal venues op:

```bash
php artisan app:add-venues
```

Haal fixtures op:

```bash
php artisan app:add-fixtures
```

## Fixture Data

Haal fixture events, lineups en statistieken op voor relevante fixtures:

```bash
php artisan app:add-fixture-data
```

Haal spelerstatistieken op voor relevante fixtures:

```bash
php artisan app:add-fixture-player-stats
```

## Football Data Center

Zie [beheer en quotaprognose](football-data-center.md) voor de migratie, configuratie, testresultaten en importprocedure. De status en dry-run hieronder doen geen providerrequests. Start de worker pas na controle van de wachtrij.

```bash
php artisan football:api-status
php artisan football:sync predictions --dry-run
php artisan queue:work football --queue=football --timeout=900 --tries=1
```

## Odds En API Predictions

Haal bookmakers op:

```bash
php artisan app:add-bookmakers
```

Haal odds op voor relevante fixtures:

```bash
php artisan app:add-odds
```

Haal odds op voor een groter toekomstvenster:

```bash
php artisan app:add-odds --days=90
```

Haal odds op inclusief recente fixtures voor development checks:

```bash
php artisan app:add-odds --include-recent
```

Haal API-FOOTBALL predictions op:

```bash
php artisan app:add-predictions
```

## Standings, Team Stats En Head-To-Head

Haal standings op:

```bash
php artisan app:add-standings
```

Importeer team statistics voor relevante teams:

```bash
php artisan app:import-team-statistics
```

Importeer team statistics voor een specifieke API-team/league/season combinatie:

```bash
php artisan app:import-team-statistics --team_id=TEAM_API_ID --league_id=LEAGUE_API_ID --season=2026
```

Forceer team statistics refresh:

```bash
php artisan app:import-team-statistics --force
```

Importeer head-to-head data voor relevante fixtures:

```bash
php artisan app:import-head-to-head
```

Importeer head-to-head data voor een specifieke fixture:

```bash
php artisan app:import-head-to-head --fixture_id=FIXTURE_ID
```

Forceer head-to-head import voor alle fixtures:

```bash
php artisan app:import-head-to-head --force
```

Forceer head-to-head import voor een specifieke fixture:

```bash
php artisan app:import-head-to-head --fixture_id=FIXTURE_ID --force
```

## Gerichte Tests

Test prediction context:

```bash
php artisan test tests/Feature/PredictionContextServiceTest.php
```

Test AI prompt builder:

```bash
php artisan test tests/Feature/AiPredictionPromptBuilderTest.php
```

Test AI prediction service:

```bash
php artisan test tests/Feature/AiPredictionServiceTest.php
```

Test AI generation command:

```bash
php artisan test tests/Feature/GenerateAiPredictionCommandTest.php
```

Test odds summary:

```bash
php artisan test tests/Feature/FixtureOddsSummaryServiceTest.php
```

Test alle backend tests:

```bash
php artisan test
```

## Handige Controlevolgorde Voor Een Fixture

1. Controleer context:

```bash
php artisan app:show-prediction-context FIXTURE_ID
```

2. Controleer OpenAI input zonder call:

```bash
php artisan app:generate-ai-prediction FIXTURE_ID --dry-run
```

3. Controleer lokaal met `php artisan predictions:publish-local --dry-run` welke wedstrijden in aanmerking komen.
4. Controleer na de geplande publicatie modelversie, aftrap en kansen op de wedstrijdpagina.
