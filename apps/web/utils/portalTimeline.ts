import type { PublicTicketEntry, TimelineEntry, TimelineEntryType } from '../types/api';

/**
 * Entry types a client may see. Everything else (assignments, service records, SLA breaches, conversions) is staff
 * only; the API already filters them, this is a second barrier so a regression there never reaches the screen.
 */
const CLIENT_VISIBLE_TYPES: TimelineEntryType[] = ['public_reply', 'status_change', 'attachment'];

export function filterClientEntries(entries: TimelineEntry[]): TimelineEntry[] {
    return entries.filter((entry) => !entry.is_internal && CLIENT_VISIBLE_TYPES.includes(entry.type));
}

/**
 * Adapts the public lookup entries to the shape of the shared timeline component.
 */
export function publicEntriesToTimeline(
    entries: PublicTicketEntry[],
    labels: { client: string; staff: string }
): TimelineEntry[] {
    return entries.map((entry, index) => ({
        id: index + 1,
        ticket_id: 0,
        type: entry.type as TimelineEntryType,
        is_internal: false,
        content: entry.content ?? null,
        metadata: entry.type === 'status_change' ? { from: entry.from ?? '', to: entry.to ?? '' } : null,
        author: entry.author_kind === undefined ? null : { id: 0, name: labels[entry.author_kind] },
        attachments: [],
        created_at: entry.created_at,
    }));
}
