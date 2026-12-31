import MatchDataTabs from '@/components/matches/details/match-data-tabs';
import MatchDetailsHero from '@/components/matches/details/match-details-hero';
import MatchInfoCard from '@/components/matches/details/match-info-card';
import MatchPredictionActionRow from '@/components/matches/details/match-prediction-action-row';
import MatchScoreCard from '@/components/matches/details/match-score-card';
import BackButton from '@/components/navigation/back-button';
import PageHead from '@/components/seo/page-head';
import { useMatchRefresh } from '@/hooks/use-match-refresh';
import type { MatchDetails as MatchDetailsType } from '@/types/match-details';

interface Props {
    match: MatchDetailsType;
}

export default function MatchDetails({ match }: Props) {
    const failed = useMatchRefresh([match], 'match');
    const pageTitle = `${match.homeTeam.name} vs ${match.awayTeam.name}`;

    return (
        <>
            <PageHead
                title={pageTitle}
                description={`View ${match.homeTeam.name} vs ${match.awayTeam.name} match details, kickoff information, lineups, stats and prediction options on MondialIQ.`}
            />

            <div className="mx-auto flex w-full max-w-7xl flex-col gap-4 lg:gap-5">
                <h1 className="sr-only">{pageTitle}</h1>
                <div className="flex items-center justify-between gap-4">
                    <BackButton />
                    <p className="text-xs font-semibold tracking-widest text-muted-foreground uppercase">
                        Wedstrijdcentrum
                    </p>
                </div>

                <div className="flex flex-col gap-4 lg:gap-5">
                    <MatchDetailsHero
                        match={match}
                        liveMatch={undefined}
                        lastUpdatedAt={match.updatedAt}
                        hasPollingError={failed}
                    />
                    <MatchPredictionActionRow match={match} />
                    {match.forecast && (
                        <section className="rounded-xl border border-border-subtle p-4 text-sm">
                            <h2 className="font-semibold">
                                Voorspelling · {match.forecast.model}
                            </h2>
                            <p>
                                Thuis {match.forecast.home ?? '–'}% · Gelijk{' '}
                                {match.forecast.draw ?? '–'}% · Uit{' '}
                                {match.forecast.away ?? '–'}%
                            </p>
                            <p>
                                Score-inschatting{' '}
                                {match.forecast.score.join(' – ')} · Geen
                                garantie op de uitslag.
                            </p>
                            {match.forecast.publishedAt && (
                                <time dateTime={match.forecast.publishedAt}>
                                    Gepubliceerd op{' '}
                                    {new Date(
                                        match.forecast.publishedAt,
                                    ).toLocaleString('nl-BE')}
                                </time>
                            )}
                        </section>
                    )}
                    <div className="grid grid-cols-1 items-start gap-8 lg:grid-cols-[minmax(0,1fr)_19rem] lg:gap-10">
                        <MatchDataTabs match={match} />
                        <aside
                            className="flex min-w-0 flex-col gap-7 border-t border-border/70 pt-7 lg:border-t-0 lg:pt-2"
                            aria-label="Wedstrijdinformatie"
                        >
                            <MatchInfoCard match={match} />
                            <MatchScoreCard match={match} />
                        </aside>
                    </div>
                </div>
            </div>
        </>
    );
}
