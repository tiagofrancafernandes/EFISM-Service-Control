import type { FieldServiceOrder, PortalServiceOrder, ServicePhoto, Ticket, TimelineEntry } from '../types/api';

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

export function makeOrder(partial: Partial<PortalServiceOrder> = {}): PortalServiceOrder {
    return {
        id: 3,
        code: 'OS-0003',
        protocol: '2026-000005',
        ticket_id: 5,
        status: 'pending',
        title: 'Printer is down',
        scheduled_for: null,
        started_at: null,
        completed_at: null,
        cancelled_at: null,
        created_at: '2026-12-12T11:00:00Z',
        ...partial,
    };
}

export function makeFieldOrder(partial: Partial<FieldServiceOrder> = {}): FieldServiceOrder {
    return {
        id: 3,
        code: 'OS-0003',
        protocol: '2026-000005',
        ticket_id: 5,
        customer_id: 1,
        technician_id: 7,
        status: 'scheduled',
        title: 'Replace the router',
        description: 'The office router keeps rebooting.',
        address: 'Rua das Flores 100, Sao Paulo',
        scheduled_for: '2026-12-12T15:00:00Z',
        started_at: null,
        completed_at: null,
        cancelled_at: null,
        has_signature: false,
        client_signer_name: null,
        client_signed_at: null,
        report_available: false,
        technical_report: null,
        checklist: [],
        ticket: { id: 5, code: 'TKT-0005', protocol: '2026-000005', title: 'Printer is down', status: 'in_progress' },
        customer: { id: 1, name: 'ACME' },
        technician: { id: 7, name: 'Tom Tech' },
        ...partial,
    };
}

export function makePhoto(partial: Partial<ServicePhoto> = {}): ServicePhoto {
    return {
        id: 40,
        attachable_type: 'service_order',
        attachable_id: 3,
        original_name: 'router.jpg',
        mime_type: 'image/jpeg',
        size: 2048,
        kind: 'before',
        created_at: '2026-12-12T12:00:00Z',
        ...partial,
    };
}
