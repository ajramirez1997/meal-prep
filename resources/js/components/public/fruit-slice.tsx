/**
 * Decorative citrus slice built from palette variables. Shared by the Sunny
 * Crate hero and its "Build Your Box" signature section.
 */
export default function FruitSlice({ className }: { className?: string }) {
    return (
        <svg viewBox="0 0 100 100" className={className} aria-hidden="true">
            <circle cx="50" cy="50" r="48" fill="currentColor" />
            <circle cx="50" cy="50" r="39" fill="var(--site-bg)" />
            <g stroke="currentColor" strokeWidth="2.5">
                <line x1="50" y1="12" x2="50" y2="88" />
                <line x1="12" y1="50" x2="88" y2="50" />
                <line x1="23" y1="23" x2="77" y2="77" />
                <line x1="77" y1="23" x2="23" y2="77" />
            </g>
        </svg>
    );
}
