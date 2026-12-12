import type { Ticket, TimelineEntry } from '../types/api';

export function makeTicket(partial: Partial<Ticket> = {}): Ticket {
    return {
        id: 5,
        protocol: '2026-000005',
        code: 'TKT-0005',
        title: 'Printer is down',
        description: 'The office printer does not turn on.',
        status: 'open',
        allowed_transitions: ['in_progress', 'waiting_client', 'resolved', 'closed'],
        priority: 'high',
        department_id: 1,
        category_id: null,
        customer_id: 1,
        requester_id: 9,
        assignee_id: null,
        department: { id: 1, name: 'Support' },
        customer: { id: 1, name: 'ACME' },
        requester: { id: 9, name: 'Rita Requester' },
        assignee: null,
        tags: ['#urgent'],
        sla_state: 'ok',
        sla_remaining_minutes: 120,
        sla_first_response_remaining_minutes: 30,
        sla_first_response_due_at: null,
        sla_resolution_due_at: null,
        first_responded_at: null,
        resolved_at: null,
        closed_at: null,
        created_at: '2026-12-12T10:00:00Z',
        updated_at: '2026-12-12T10:00:00Z',
        ...partial,
    };
}

export function makeEntry(partial: Partial<TimelineEntry> = {}): TimelineEntry {
    return {
        id: 1,
        ticket_id: 5,
        type: 'public_reply',
        is_internal: false,
        content: 'We are looking into it.',
        metadata: null,
        author: { id: 2, name: 'Ana Agent' },
        attachments: [],
        created_at: '2026-12-12T10:05:00Z',
        ...partial,
    };
}

export function paginated<T>(
    data: T[],
    overrides: Partial<{ current_page: number; last_page: number; total: number }> = {}
) {
    return {
        data,
        meta: {
            current_page: 1,
            last_page: 1,
            per_page: 15,
            total: data.length,
            from: data.length > 0 ? 1 : null,
            to: data.length > 0 ? data.length : null,
            ...overrides,
        },
    };
}
