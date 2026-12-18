type StatBarProps = {
    /** Row label, e.g. the dish name. */
    label: string;
    /** The numeric value this row's bar scales against `max`. */
    value: number;
    /** The largest value in the list — the 100% mark. */
    max: number;
    /** Pre-formatted count text, e.g. "3 ordered" or "3×". */
    valueLabel: string;
};

/**
 * One horizontal stat row — label, proportional bar, count. Shared by the
 * dashboard's "Orders by dish" and "Current subscription picks" lists so
 * both breakdowns read exactly the same way.
 */
export default function StatBar({
    label,
    value,
    max,
    valueLabel,
}: StatBarProps) {
    const percent = max > 0 ? Math.round((value / max) * 100) : 0;

    return (
        <li className="flex flex-col gap-1">
            <div className="flex items-baseline justify-between gap-3 text-sm">
                <span className="truncate font-medium text-slate-900 dark:text-slate-100">
                    {label}
                </span>
                <span className="shrink-0 tabular-nums text-slate-600 dark:text-slate-400">
                    {valueLabel}
                </span>
            </div>
            <div
                role="img"
                aria-label={`${label}: ${valueLabel}`}
                className="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"
            >
                <div
                    className="h-full rounded-full bg-indigo-600 dark:bg-indigo-500"
                    style={{ width: `${percent}%` }}
                />
            </div>
        </li>
    );
}
