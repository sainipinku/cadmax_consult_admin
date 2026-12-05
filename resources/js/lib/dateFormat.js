import { format } from 'date-fns';

/**
 * Format a timestamp string safely using date-fns without loading moment.js.
 */
export function formatDisplayDateTime(value, pattern = 'MMM d, yyyy h:mm a', fallback = '--') {
    if (!value) {
        return fallback;
    }

    const parsed = new Date(value);
    if (Number.isNaN(parsed.getTime())) {
        return String(value);
    }

    return format(parsed, pattern);
}
