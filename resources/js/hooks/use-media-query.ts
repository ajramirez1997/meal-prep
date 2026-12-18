import { useEffect, useState } from 'react';

/**
 * Tracks a CSS media query. Always false during SSR and before mount, so
 * server and client markup match; effects that depend on it re-run after
 * hydration once the real value is known.
 */
export function useMediaQuery(query: string): boolean {
    const [matches, setMatches] = useState(false);

    useEffect(() => {
        const mediaQuery = window.matchMedia(query);
        const update = () => setMatches(mediaQuery.matches);

        update();
        mediaQuery.addEventListener('change', update);

        return () => mediaQuery.removeEventListener('change', update);
    }, [query]);

    return matches;
}
