import { useEffect, useState } from 'react';
import type { FocusEvent, KeyboardEvent } from 'react';
import { usePrefersReducedMotion } from '@/hooks/use-prefers-reduced-motion';

const AUTO_ADVANCE_MS = 5000;

type UseHeroDishesOptions = {
    /** Number of selectable dishes; 0 or 1 disables auto-advance. */
    count: number;
};

/**
 * Shared per-dish hero state machine used by all three storefront heroes:
 * the selected index, pausable auto-advance (pauses on hover, focus or a
 * hidden tab; never advances under reduced motion) and the keyboard
 * navigation handlers. Every hero behaves identically functionally while
 * rendering its own unique composition.
 */
export function useHeroDishes({ count }: UseHeroDishesOptions) {
    const reducedMotion = usePrefersReducedMotion();
    const [selected, setSelected] = useState(0);
    const [paused, setPaused] = useState(false);
    const [tabVisible, setTabVisible] = useState(true);

    // Auto-advance only while the tab is visible; never under reduced motion.
    useEffect(() => {
        const update = () => setTabVisible(document.visibilityState === 'visible');

        update();
        document.addEventListener('visibilitychange', update);

        return () => document.removeEventListener('visibilitychange', update);
    }, []);

    useEffect(() => {
        if (reducedMotion || paused || !tabVisible || count < 2) {
            return;
        }

        const id = window.setInterval(
            () => setSelected((index) => (index + 1) % count),
            AUTO_ADVANCE_MS,
        );

        return () => window.clearInterval(id);
    }, [reducedMotion, paused, tabVisible, count]);

    const move = (delta: number) => {
        if (count > 0) {
            setSelected((index) => (index + delta + count) % count);
        }
    };

    const onKeyDown = (event: KeyboardEvent) => {
        switch (event.key) {
            case 'ArrowDown':
            case 'ArrowRight': {
                event.preventDefault();
                move(1);
                break;
            }
            case 'ArrowUp':
            case 'ArrowLeft': {
                event.preventDefault();
                move(-1);
                break;
            }
            case 'Home': {
                event.preventDefault();
                setSelected(0);
                break;
            }
            case 'End': {
                event.preventDefault();
                setSelected(Math.max(0, count - 1));
                break;
            }
        }
    };

    const pause = () => setPaused(true);
    const resume = () => setPaused(false);

    // Focus leaving the hero entirely resumes auto-advance.
    const onBlurCapture = (event: FocusEvent<HTMLElement>) => {
        const related = event.relatedTarget;

        if (!(related instanceof Node) || !event.currentTarget.contains(related)) {
            resume();
        }
    };

    return {
        selected,
        setSelected,
        paused,
        pause,
        resume,
        move,
        onKeyDown,
        onBlurCapture,
    };
}
