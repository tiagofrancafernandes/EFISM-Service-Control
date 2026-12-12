import type { TimelineEntry } from '../types/api';

export interface TimelineView {
    icon: string;
    /** i18n key of the entry headline. */
    labelKey: string;
    labelParams: Record<string, string>;
    /** Messages (replies, notes) show their body in a bubble; system events only show the headline. */
    isMessage: boolean;
    isInternal: boolean;
}

const MESSAGE_TYPES = ['public_reply', 'internal_note'];

const ICONS: Record<string, string> = {
    public_reply: 'tabler:message-2',
    internal_note: 'tabler:lock',
    status_change: 'tabler:arrows-exchange',
    assignment: 'tabler:user-check',
    attachment: 'tabler:paperclip',
    os_converted: 'tabler:tool',
    os_completed: 'tabler:circle-check',
    os_cancelled: 'tabler:circle-x',
    service_record: 'tabler:phone-call',
    sla_breach: 'tabler:alarm-off',
};

function snapshotName(value: unknown): string {
    if (typeof value === 'object' && value !== null) {
        const name = (value as Record<string, unknown>).name;

        if (typeof name === 'string') {
            return name;
        }
    }

    return '';
}

function metadataString(entry: TimelineEntry, key: string): string {
    const value = entry.metadata?.[key];

    if (typeof value === 'string') {
        return value;
    }

    return '';
}

/**
 * Presentation model of one timeline entry. Unknown types (added by newer API versions) degrade to a generic line.
 */
export function describeTimelineEntry(entry: TimelineEntry): TimelineView {
    const author = entry.author?.name ?? '';
    const base = {
        icon: ICONS[entry.type] ?? 'tabler:point',
        isMessage: MESSAGE_TYPES.includes(entry.type),
        isInternal: entry.is_internal,
    };

    if (entry.type === 'status_change') {
        return {
            ...base,
            labelKey: 'timeline.statusChange',
            labelParams: { from: metadataString(entry, 'from'), to: metadataString(entry, 'to'), author },
        };
    }

    if (entry.type === 'assignment') {
        const assignee = snapshotName(entry.metadata?.to);

        return {
            ...base,
            labelKey: assignee === '' ? 'timeline.unassigned' : 'timeline.assigned',
            labelParams: { assignee, author },
        };
    }

    return { ...base, labelKey: `timeline.type.${entry.type}`, labelParams: { author } };
}
