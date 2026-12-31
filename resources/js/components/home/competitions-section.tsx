export type Competition = { id: number; name: string; season: number };
export default function CompetitionsSection({
    competitions,
}: {
    competitions: Competition[];
}) {
    return (
        <section
            id="competities"
            className="scroll-mt-20 px-5 py-20 sm:px-8 sm:py-28 lg:py-32"
        >
            <div className="mx-auto max-w-7xl">
                <header className="max-w-2xl">
                    <p className="text-xs font-semibold tracking-[0.18em] text-primary uppercase">
                        Competities
                    </p>
                    <h2 className="mt-4 text-3xl font-black tracking-[-0.035em] sm:text-5xl">
                        Beschikbare competities
                    </h2>
                    <p className="mt-4 text-muted-foreground">
                        {competitions.length
                            ? 'Het jaartal geeft de start van het seizoen aan.'
                            : 'Er zijn momenteel geen competities met een wedstrijdkalender.'}
                    </p>
                </header>
                <div className="mt-12 grid grid-cols-2 gap-2 sm:grid-cols-3 sm:gap-3 lg:grid-cols-4">
                    {competitions.map(({ id, name, season }) => (
                        <div
                            key={[id, season].join('-')}
                            className="group flex min-h-24 items-center gap-4 rounded-xl border border-border-subtle bg-surface p-4 transition hover:-translate-y-0.5 hover:border-[#3a433e] hover:bg-surface-interactive sm:p-5"
                        >
                            <span className="flex size-10 shrink-0 items-center justify-center rounded-lg border border-border-strong bg-surface-interactive text-[0.65rem] font-bold tracking-[0.12em] text-[#89918c]">
                                {season}
                            </span>
                            <span className="min-w-0 text-sm leading-5 font-semibold wrap-anywhere text-foreground">
                                {name}
                            </span>
                        </div>
                    ))}
                </div>
            </div>
        </section>
    );
}
