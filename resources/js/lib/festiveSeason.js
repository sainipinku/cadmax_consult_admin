/**
 * Seasonal festive gating for Track My Survey public pages.
 *
 * Automatic calendar schedule:
 * - Dec 15 – Dec 26: 'christmas' (SnowDriftLayer)
 * - Dec 27 – Jan 7:  'newyear'   (NewYearCelebrationLayer)
 *
 * URL query overrides (for previews & QA):
 * - `?newyear=1` or `?festive=newyear`   -> force 'newyear'
 * - `?festive=christmas` or `?snow=1`    -> force 'christmas'
 * - `?festive=1` or `?festive=true`      -> force active seasonal theme ('newyear' on Dec 27-Jan 7, else 'newyear')
 * - `?festive=0` / `?festive=false` / `?newyear=0` -> disable all seasonal effects
 */
export function getFestiveTheme(now = new Date(), search = null) {
    const queryString =
        search !== null
            ? search
            : typeof window !== 'undefined'
                ? window.location.search
                : '';

    if (queryString) {
        const params = new URLSearchParams(queryString);
        const newYearParam = params.get('newyear');
        if (newYearParam !== null) {
            const norm = newYearParam.trim().toLowerCase();
            if (norm === '1' || norm === 'true') return 'newyear';
            if (norm === '0' || norm === 'false') return null;
        }

        const snowParam = params.get('snow');
        if (snowParam !== null) {
            const norm = snowParam.trim().toLowerCase();
            if (norm === '1' || norm === 'true') return 'christmas';
            if (norm === '0' || norm === 'false') return null;
        }

        const festiveParam = params.get('festive');
        if (festiveParam !== null) {
            const norm = festiveParam.trim().toLowerCase();
            if (norm === '0' || norm === 'false' || norm === 'off' || norm === 'none') return null;
            if (norm === 'christmas' || norm === 'snow' || norm === 'santa') return 'christmas';
            if (norm === 'newyear' || norm === 'ny' || norm === '1' || norm === 'true') return 'newyear';
        }
    }

    const month = now.getMonth(); // 0-indexed: 11 = December, 0 = January
    const day = now.getDate();

    if (month === 11 && day >= 15 && day <= 26) {
        return 'christmas';
    }

    if ((month === 11 && day >= 27) || (month === 0 && day <= 7)) {
        return 'newyear';
    }

    return null;
}

/**
 * Returns true when the Christmas snow & Santa overlay should run.
 */
export function isChristmasSeason(now = new Date(), search = null) {
    return getFestiveTheme(now, search) === 'christmas';
}

/**
 * Returns true when the New Year celebration overlay should run.
 */
export function isNewYearSeason(now = new Date(), search = null) {
    return getFestiveTheme(now, search) === 'newyear';
}

/**
 * Backwards-compatible helper: true whenever any festive theme is active.
 */
export function isFestiveSeason(now = new Date(), search = null) {
    return getFestiveTheme(now, search) !== null;
}

/**
 * Computes the New Year target year cleanly:
 * - Late December (e.g. Dec 28, 2026) -> 2027
 * - January (e.g. Jan 1–7, 2027) -> 2027
 */
export function getCelebrationYear(now = new Date()) {
    const month = now.getMonth();
    const year = now.getFullYear();
    return month >= 6 ? year + 1 : year;
}
