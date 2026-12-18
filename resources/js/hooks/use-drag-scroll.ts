import { useCallback, useRef, useState } from 'react';
import type { PointerEvent as ReactPointerEvent } from 'react';

/**
 * Mouse drag-to-scroll for wide overflow containers (data tables, timelines).
 * Touch and wheel scrolling stay native. A drag never starts from an
 * interactive element (buttons, links, inputs), so clicks keep working.
 */
export function useDragScroll<T extends HTMLElement>() {
    const ref = useRef<T | null>(null);
    const drag = useRef<{ startX: number; startScrollLeft: number } | null>(null);
    const [isDragging, setIsDragging] = useState(false);

    const onPointerDown = useCallback(
        (event: ReactPointerEvent<T>): void => {
            if (event.pointerType !== 'mouse' || event.button !== 0) {
                return;
            }

            const element = ref.current;

            if (!element || element.scrollWidth <= element.clientWidth) {
                return;
            }

            if (
                event.target instanceof Element &&
                event.target.closest('button, a, input, select, textarea, label, [data-no-drag]')
            ) {
                return;
            }

            drag.current = { startX: event.clientX, startScrollLeft: element.scrollLeft };
            setIsDragging(true);
            element.setPointerCapture(event.pointerId);
        },
        [],
    );

    const onPointerMove = useCallback((event: ReactPointerEvent<T>): void => {
        const state = drag.current;
        const element = ref.current;

        if (!state || !element) {
            return;
        }

        element.scrollLeft = state.startScrollLeft - (event.clientX - state.startX);
    }, []);

    const endDrag = useCallback((): void => {
        drag.current = null;
        setIsDragging(false);
    }, []);

    const bind = {
        onPointerDown,
        onPointerMove,
        onPointerUp: endDrag,
        onPointerCancel: endDrag,
    };

    return { ref, isDragging, bind };
}
