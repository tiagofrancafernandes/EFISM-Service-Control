import { describe, expect, it } from 'vitest';
import { findFileIssue, MAX_FILE_BYTES } from '../../utils/portalAttachments';
import { resolvePortalProgress } from '../../utils/portalProgress';
import { filterClientEntries, publicEntriesToTimeline } from '../../utils/portalTimeline';
import { makeEntry, makeOrder } from '../fixtures';

describe('resolvePortalProgress', () => {
    it('starts at "received" for an untouched open ticket', () => {
        const progress = resolvePortalProgress('open');

        expect(progress.currentStep).toBe('received');
        expect(progress.steps.map((step) => step.state)).toEqual(['current', 'upcoming', 'upcoming', 'upcoming']);
    });

    it.each(['in_progress', 'waiting_client', 'waiting_part'] as const)('maps %s to "analysis"', (status) => {
        expect(resolvePortalProgress(status).currentStep).toBe('analysis');
    });

    it('flags that the client is the one expected to answer', () => {
        expect(resolvePortalProgress('waiting_client').waitingForClient).toBe(true);
        expect(resolvePortalProgress('waiting_part').waitingForClient).toBe(false);
    });

    it('moves an open ticket with an order to "analysis" and reports the scheduled visit', () => {
        const progress = resolvePortalProgress('open', [
            makeOrder({ status: 'scheduled', scheduled_for: '2026-12-20T09:00:00Z' }),
        ]);

        expect(progress.currentStep).toBe('analysis');
        expect(progress.scheduledFor).toBe('2026-12-20T09:00:00Z');
    });

    it('maps an order in progress to "technician on the way"', () => {
        const progress = resolvePortalProgress('in_progress', [makeOrder({ status: 'in_progress' })]);

        expect(progress.currentStep).toBe('technician');
        expect(progress.steps.map((step) => step.state)).toEqual(['done', 'done', 'current', 'upcoming']);
    });

    it.each(['resolved', 'closed'] as const)('treats a %s ticket as completed with every step done', (status) => {
        const progress = resolvePortalProgress(status, [makeOrder({ status: 'in_progress' })]);

        expect(progress.currentStep).toBe('completed');
        expect(progress.steps.every((step) => step.state === 'done')).toBe(true);
    });

    it('treats a finished order without other active orders as completed', () => {
        expect(resolvePortalProgress('in_progress', [makeOrder({ status: 'completed' })]).currentStep).toBe(
            'completed'
        );
    });

    it('keeps the ticket in analysis when a cancelled order is the only one', () => {
        expect(resolvePortalProgress('in_progress', [makeOrder({ status: 'cancelled' })]).currentStep).toBe('analysis');
        expect(resolvePortalProgress('open', [makeOrder({ status: 'cancelled' })]).currentStep).toBe('received');
    });
});

describe('filterClientEntries', () => {
    it('drops internal entries and staff-only entry types even if the API sent them', () => {
        const entries = [
            makeEntry({ id: 1, type: 'public_reply' }),
            makeEntry({ id: 2, type: 'internal_note', is_internal: true, content: 'secret' }),
            makeEntry({ id: 3, type: 'assignment' }),
            makeEntry({ id: 4, type: 'service_record' }),
            makeEntry({ id: 5, type: 'sla_breach' }),
            makeEntry({ id: 6, type: 'os_converted' }),
            makeEntry({ id: 7, type: 'status_change', metadata: { from: 'open', to: 'in_progress' } }),
            makeEntry({ id: 8, type: 'public_reply', is_internal: true }),
        ];

        expect(filterClientEntries(entries).map((entry) => entry.id)).toEqual([1, 7]);
    });
});

describe('publicEntriesToTimeline', () => {
    it('adapts public lookup entries to timeline entries with translated authors', () => {
        const entries = publicEntriesToTimeline(
            [
                { type: 'public_reply', content: 'Hi', author_kind: 'client', created_at: '2026-12-12T10:00:00Z' },
                { type: 'public_reply', content: 'Hello', author_kind: 'staff', created_at: '2026-12-12T10:05:00Z' },
                { type: 'status_change', from: 'open', to: 'in_progress', created_at: '2026-12-12T10:06:00Z' },
            ],
            { client: 'Requester', staff: 'Support' }
        );

        expect(entries.map((entry) => entry.author?.name ?? null)).toEqual(['Requester', 'Support', null]);
        expect(entries[2].metadata).toEqual({ from: 'open', to: 'in_progress' });
        expect(entries.every((entry) => !entry.is_internal)).toBe(true);
    });
});

describe('findFileIssue', () => {
    const file = (name: string, type: string, size = 10) => new File([new Uint8Array(size)], name, { type });

    it('accepts images, audio and pdf within the limits', () => {
        expect(findFileIssue([file('a.png', 'image/png'), file('b.pdf', 'application/pdf')])).toBeNull();
    });

    it('rejects too many files, oversized files and disallowed types', () => {
        expect(findFileIssue(Array.from({ length: 6 }, () => file('a.png', 'image/png')))).toBe(
            'portal.validation.filesTooMany'
        );
        expect(findFileIssue([file('big.png', 'image/png', MAX_FILE_BYTES + 1)])).toBe(
            'portal.validation.fileTooLarge'
        );
        expect(findFileIssue([file('run.exe', 'application/x-msdownload')])).toBe('portal.validation.fileType');
    });
});
