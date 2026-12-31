import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { usePageVisibility } from '@/hooks/use-page-visibility';
import { isLiveStatus } from '@/utils/match-status';

type TimedMatch = {
    kickoffAt: string;
    status: string;
    statusShort?: string | null;
};

export function useMatchRefresh(
    matches: TimedMatch[],
    prop: 'fixtures' | 'match',
) {
    const [failed, setFailed] = useState(false);
    const visible = usePageVisibility();
    useEffect(() => {
        if (!visible) {
            return;
        }

        let pending = false;
        const timer = window.setInterval(() => {
            if (
                pending ||
                !matches.some((match) => {
                    const minutes =
                        (Date.now() - Date.parse(match.kickoffAt)) / 60000;

                    return (
                        isLiveStatus(match.status, match.statusShort) ||
                        (minutes >= -5 &&
                            minutes <= 240 &&
                            (!match.statusShort ||
                                ['NS', 'TBD', 'INT', 'SUSP'].includes(
                                    match.statusShort,
                                )))
                    );
                })
            ) {
                return;
            }

            pending = true;
            router.reload({
                only: [prop],
                onSuccess: () => setFailed(false),
                onError: () => setFailed(true),
                onNetworkError: () => setFailed(true),
                onFinish: () => {
                    pending = false;
                },
            });
        }, 60000);

        return () => window.clearInterval(timer);
    }, [visible, matches, prop]);

    return failed;
}
