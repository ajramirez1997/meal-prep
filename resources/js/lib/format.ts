/**
 * Formats a 24h settings time ("17:00") as a 12h label ("5:00 PM").
 * Falls back to the raw value when it cannot be parsed.
 */
export function formatCutoffTime(value: string): string {
    const [hours, minutes] = value.split(':').map(Number);

    if (!Number.isFinite(hours) || hours < 0 || hours > 23) {
        return value;
    }

    const date = new Date(2000, 0, 1, hours, Number.isFinite(minutes) ? minutes : 0);

    return date.toLocaleTimeString('en-US', {
        hour: 'numeric',
        minute: '2-digit',
    });
}
