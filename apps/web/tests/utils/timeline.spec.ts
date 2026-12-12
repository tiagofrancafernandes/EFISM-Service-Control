import { describe, expect, it } from 'vitest';
import type { TimelineEntry } from '../../types/api';
import { describeTimelineEntry } from '../../utils/timeline';

function entry(partial: Partial<TimelineEntry>): TimelineEntry {
    return {
        id: 1,
        ticket_id: 1,
        type: 'public_reply',
        is_internal: false,
        content: 'hi',
        metadata: null,
        author: { id: 2, name: 'Ana' },
        created_at: '2026-12-12T10:00:00Z',
        ...partial,
    };
}

describe('describeTimelineEntry', () => {
    it('treats replies and notes as messages and flags the internal one', () => {
        expect(describeTimelineEntry(entry({ type: 'public_reply' }))).toMatchObject({
            isMessage: true,
            isInternal: false,
        });
        expect(describeTimelineEntry(entry({ type: 'internal_note', is_internal: true }))).toMatchObject({
            isMessage: true,
            isInternal: true,
            icon: 'tabler:lock',
        });
    });

    it('builds the status change headline from the metadata', () => {
        const view = describeTimelineEntry(
            entry({ type: 'status_change', metadata: { from: 'open', to: 'resolved' } })
        );

        expect(view.isMessage).toBe(false);
        expect(view.labelKey).toBe('timeline.statusChange');
        expect(view.labelParams).toMatchObject({ from: 'open', to: 'resolved', author: 'Ana' });
    });

    it('distinguishes assignment from unassignment', () => {
        const assigned = describeTimelineEntry(entry({ type: 'assignment', metadata: { to: { id: 3, name: 'Bob' } } }));
        const removed = describeTimelineEntry(
            entry({ type: 'assignment', metadata: { from: { id: 3, name: 'Bob' }, to: null } })
        );

        expect(assigned.labelKey).toBe('timeline.assigned');
        expect(assigned.labelParams.assignee).toBe('Bob');
        expect(removed.labelKey).toBe('timeline.unassigned');
    });

    it('degrades gracefully for unknown future types', () => {
        const view = describeTimelineEntry(entry({ type: 'brand_new' as TimelineEntry['type'], author: null }));

        expect(view.icon).toBe('tabler:point');
        expect(view.labelKey).toBe('timeline.type.brand_new');
        expect(view.labelParams.author).toBe('');
    });
});
