import type { SVGAttributes } from 'react';

/**
 * Neutral "Meal Prep" mark: a plate (ring) with a dome of food in the
 * center. Geometric on purpose — it must read clearly at sidebar size.
 *
 * The fills are explicit light/dark tokens, never inherited `currentColor`:
 * the mark sits on a slate-900 box in light mode and a slate-100 box in
 * dark mode, so it flips to the opposite slate in each — visible on both.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
            <path
                className="fill-slate-50 dark:fill-slate-900"
                fillRule="evenodd"
                clipRule="evenodd"
                d="M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10Zm0-4a6 6 0 1 0 0-12 6 6 0 0 0 0 12Z"
            />
            <path
                className="fill-slate-50 dark:fill-slate-900"
                d="M8.5 12a3.5 3.5 0 0 1 7 0Z"
            />
        </svg>
    );
}
