/**
 * Determines whether the festive snow & Santa overlay should be active.
 * Runs automatically from Dec 15 through Jan 2 (inclusive), with URL query overrides
 * `?festive=1` / `?festive=true` (force on) and `?festive=0` / `?festive=false` (force off).
 */
export function isFestiveSeason(now = new Date(), search = null) {
    const queryString =
        search !== null
            ? search
            : typeof window !== 'undefined'
                ? window.location.search
                : '';

    if (queryString) {
        const params = new URLSearchParams(queryString);
        const override = params.get('festive');
        if (override !== null) {
            const normalized = override.trim().toLowerCase();
            if (normalized === '1' || normalized === 'true') return true;
            if (normalized === '0' || normalized === 'false') return false;
        }
    }

    const month = now.getMonth(); // 0-indexed: 11 = December, 0 = January
    const day = now.getDate();

    return (month === 11 && day >= 15) || (month === 0 && day <= 2);
}
