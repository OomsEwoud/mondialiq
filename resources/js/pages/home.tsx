import { Link } from '@inertiajs/react';

import AccuracySection from '@/components/home/accuracy-section';
import CompetitionsSection from '@/components/home/competitions-section';
import type { Competition } from '@/components/home/competitions-section';
import FaqSection from '@/components/home/faq-section';
import HowItWorksSection from '@/components/home/how-it-works-section';
import MatchAnalysisSection from '@/components/home/match-analysis-section';
import PredictionPreview from '@/components/home/prediction-preview';
import PublicHeader from '@/components/home/public-header';
import PageHead from '@/components/seo/page-head';
import { matches, predictions, privacy } from '@/routes';

export default function Home({
    competitions,
}: {
    competitions: Competition[];
}) {
    return (
        <div className="min-h-screen bg-background font-sans text-foreground selection:bg-[#36a96b]/30">
            <PageHead
                title="MondialiQ - Voetbal voorspeld door data"
                description="Ontdek AI-voorspellingen, winstkansen en wedstrijdanalyses voor de competities die jij volgt."
            />
            <PublicHeader />
            <main>
                <section className="relative overflow-hidden border-b border-border-subtle">
                    <div className="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_80%_18%,rgba(54,169,107,0.08),transparent_30%)]" />
                    <div className="relative mx-auto grid max-w-7xl gap-14 px-5 py-16 sm:px-8 sm:py-20 lg:grid-cols-[1.02fr_0.98fr] lg:items-center lg:gap-20 lg:py-24">
                        <div>
                            <div className="inline-flex items-center gap-2.5 text-[0.68rem] font-semibold tracking-[0.18em] text-text-secondary uppercase">
                                <span className="size-1.5 rounded-full bg-[#36a96b]" />
                                Voetbalvoorspellingen · 1X2
                            </div>
                            <h1 className="mt-7 max-w-3xl text-[clamp(2.75rem,6vw,5.5rem)] leading-[1.02] font-black tracking-[-0.065em] text-balance">
                                Zie wat de cijfers verwachten{' '}
                                <span className="text-[#9ebaa9]">
                                    vóór de aftrap.
                                </span>
                            </h1>
                            <p className="mt-7 max-w-xl text-base leading-7 text-muted-foreground sm:text-lg sm:leading-8">
                                MondialiQ analyseert vorm, kansen en
                                wedstrijddata om de meest waarschijnlijke
                                uitslag te tonen — met heldere context bij elke
                                voorspelling.
                            </p>
                            <div className="mt-9 flex flex-col gap-3 sm:flex-row">
                                <Link
                                    href={predictions()}
                                    className="inline-flex min-h-12 items-center justify-center rounded-xl bg-crest-surface px-6 text-sm font-bold text-background transition hover:bg-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:translate-y-px"
                                >
                                    Bekijk voorspellingen
                                </Link>
                                <Link
                                    href={matches()}
                                    className="inline-flex min-h-12 items-center justify-center rounded-xl border border-border-strong bg-surface px-6 text-sm font-semibold text-[#d7dad7] transition hover:border-border-strong hover:bg-surface-interactive focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:translate-y-px"
                                >
                                    Bekijk wedstrijden
                                </Link>
                            </div>
                            <dl className="mt-10 flex flex-wrap gap-x-7 gap-y-3 border-t border-border-subtle pt-5 text-sm">
                                {(
                                    [
                                        ['13', 'competities'],
                                        ['', 'Dagelijkse AI-updates'],
                                        ['', 'Geen gokken'],
                                    ] as const
                                ).map(([value, label]) => (
                                    <div key={label} className="flex gap-1.5">
                                        {value && (
                                            <dd className="font-semibold text-foreground">
                                                {value}
                                            </dd>
                                        )}
                                        <dt className="text-text-muted">
                                            {label}
                                        </dt>
                                    </div>
                                ))}
                            </dl>
                        </div>
                        <PredictionPreview />
                    </div>
                </section>
                <section className="border-b border-border-subtle bg-surface px-5 py-5 sm:px-8">
                    <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-center gap-x-8 gap-y-3 text-[0.68rem] font-semibold tracking-[0.12em] text-text-muted uppercase sm:justify-between">
                        <span>Wedstrijdanalyse vóór aftrap</span>
                        <span>Vorm · xG · kansen</span>
                        <span>Confidence met context</span>
                        <span>Resultaten transparant gevolgd</span>
                    </div>
                </section>
                <HowItWorksSection />
                <MatchAnalysisSection />
                <CompetitionsSection competitions={competitions} />
                <AccuracySection />
                <FaqSection />
                <section className="border-t border-border-subtle px-5 py-20 text-center sm:px-8 sm:py-28">
                    <p className="text-xs font-semibold tracking-[0.18em] text-[#7d857f] uppercase">
                        Analyse vóór de aftrap
                    </p>
                    <h2 className="mx-auto mt-5 max-w-3xl text-4xl leading-tight font-black tracking-[-0.04em] sm:text-6xl">
                        MondialiQ — Voetbal voorspeld door data.
                    </h2>
                    <p className="mt-5 text-sm text-muted-foreground">
                        Volg AI-voorspellingen, statistieken en analyses voor
                        jouw favoriete competities.
                    </p>
                    <Link
                        href={predictions()}
                        className="mt-8 inline-flex min-h-12 items-center justify-center rounded-xl bg-crest-surface px-7 text-sm font-bold text-background transition hover:bg-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none active:translate-y-px"
                    >
                        Bekijk de voorspellingen
                    </Link>
                </section>
            </main>
            <footer className="border-t border-border-subtle px-5 py-8 sm:px-8">
                <div className="mx-auto flex max-w-7xl flex-col gap-3 text-xs text-text-muted sm:flex-row sm:items-center sm:justify-between">
                    <span className="font-semibold text-muted-foreground">
                        MondialiQ
                    </span>
                    <a href={privacy.url()}>Privacy en cookies</a>
                    <span>
                        © {new Date().getFullYear()} · AI-inzichten voor
                        voetbalfans
                    </span>
                </div>
            </footer>
        </div>
    );
}
