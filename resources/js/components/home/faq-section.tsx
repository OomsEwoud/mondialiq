import { ChevronDown } from 'lucide-react';

const faqs = [
    [
        'Is MondialiQ gratis?',
        'Ja. Je kunt gratis wedstrijden, AI-voorspellingen en analyses bekijken voor de ondersteunde competities.',
    ],
    [
        'Welke competities zijn beschikbaar?',
        'Onder Competities vind je de beschikbare wedstrijdkalenders per seizoen.',
    ],
    [
        'Hoe worden de AI-voorspellingen gemaakt?',
        'Het lokale Poisson-model gebruikt eerdere eindstanden in hetzelfde seizoen. Na minstens tien duels schat het de kansen op thuiswinst, gelijkspel en uitwinst. Bij verouderde gegevens kan een voorspelling ontbreken.',
    ],
    [
        'Hoe betrouwbaar zijn de voorspellingen?',
        'Elke voorspelling is een waarschijnlijkheidsinschatting, geen zekerheid. De confidence helpt je de modelverwachting in de juiste context te lezen.',
    ],
    [
        'Kan ik mijn favoriete clubs volgen?',
        'MondialiQ is ingericht om competities, clubs en relevante wedstrijden doorheen het seizoen overzichtelijk te volgen.',
    ],
    [
        'Kan ik ook mijn eigen voorspelling maken?',
        'Eigen voorspellingen blijven een secundaire mogelijkheid waarmee je jouw voetbalgevoel kunt vergelijken met de AI-analyse.',
    ],
] as const;

export default function FaqSection() {
    return (
        <section className="border-t border-border-subtle bg-surface px-5 py-20 sm:px-8 sm:py-28">
            <div className="mx-auto grid max-w-7xl gap-10 lg:grid-cols-[0.7fr_1.3fr] lg:gap-20">
                <header>
                    <p className="text-xs font-semibold tracking-[0.18em] text-primary uppercase">
                        FAQ
                    </p>
                    <h2 className="mt-4 text-3xl font-black tracking-[-0.035em] sm:text-5xl">
                        Veelgestelde vragen
                    </h2>
                </header>
                <div className="border-t border-border-strong">
                    {faqs.map(([question, answer]) => (
                        <details
                            key={question}
                            className="group border-b border-border-strong"
                        >
                            <summary className="flex min-h-20 list-none items-center justify-between gap-5 py-5 text-left font-semibold text-[#e1e3df] transition outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset [&::-webkit-details-marker]:hidden">
                                {question}
                                <ChevronDown
                                    aria-hidden="true"
                                    className="size-5 shrink-0 text-text-muted transition-transform duration-200 group-open:rotate-180"
                                />
                            </summary>
                            <div className="grid grid-rows-[0fr] transition-[grid-template-rows] duration-200 group-open:grid-rows-[1fr]">
                                <div className="overflow-hidden">
                                    <p className="max-w-2xl pb-6 text-sm leading-7 text-muted-foreground">
                                        {answer}
                                    </p>
                                </div>
                            </div>
                        </details>
                    ))}
                </div>
            </div>
        </section>
    );
}
