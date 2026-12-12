export interface PaginationMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface Paginated<T> {
    data: T[];
    meta: PaginationMeta;
}

export interface Summary {
    id: number;
    name: string;
}

export const TICKET_STATUSES = ['open', 'in_progress', 'waiting_client', 'waiting_part', 'resolved', 'closed'] as const;
export type TicketStatus = (typeof TICKET_STATUSES)[number];

export const TICKET_PRIORITIES = ['low', 'medium', 'high', 'critical'] as const;
export type TicketPriority = (typeof TICKET_PRIORITIES)[number];

export const SERVICE_CHANNELS = ['phone', 'email', 'in_person', 'chat'] as const;
export type ServiceChannel = (typeof SERVICE_CHANNELS)[number];

export type TimelineEntryType =
    | 'public_reply'
    | 'internal_note'
    | 'status_change'
    | 'assignment'
    | 'attachment'
    | 'os_converted'
    | 'service_record'
    | 'sla_breach'
    | 'os_completed'
    | 'os_cancelled';

export type SlaStateValue = 'none' | 'ok' | 'warning' | 'breached' | 'paused';

export interface Ticket {
    id: number;
    protocol: string;
    code: string;
    title: string;
    description: string;
    status: TicketStatus;
    allowed_transitions: TicketStatus[];
    priority: TicketPriority;
    department_id: number | null;
    category_id: number | null;
    customer_id: number | null;
    requester_id: number | null;
    assignee_id: number | null;
    department?: Summary | null;
    category?: Summary | null;
    customer?: Summary | null;
    requester?: Summary | null;
    assignee?: Summary | null;
    tags?: string[];
    sla_state: SlaStateValue;
    sla_remaining_minutes: number | null;
    sla_first_response_remaining_minutes: number | null;
    sla_first_response_due_at: string | null;
    sla_resolution_due_at: string | null;
    first_responded_at: string | null;
    resolved_at: string | null;
    closed_at: string | null;
    created_at: string | null;
    updated_at: string | null;
}

export interface TimelineAttachment {
    id: number;
    original_name: string;
    mime_type: string;
    size: number;
}

export interface TimelineEntry {
    id: number;
    ticket_id: number;
    type: TimelineEntryType;
    is_internal: boolean;
    content: string | null;
    metadata: Record<string, unknown> | null;
    author?: Summary | null;
    attachments?: TimelineAttachment[];
    created_at: string | null;
}

export interface ServiceRecord {
    id: number;
    ticket_id: number;
    channel: ServiceChannel;
    minutes_spent: number;
    summary: string;
    author?: Summary | null;
    created_at: string | null;
}

export interface Attachment {
    id: number;
    attachable_type: string;
    attachable_id: number;
    original_name: string;
    mime_type: string;
    size: number;
    uploaded_by?: Summary | null;
    created_at: string | null;
}

export interface Tag {
    id: number;
    name: string;
    slug: string;
}

export interface Department {
    id: number;
    name: string;
    slug: string;
    email: string | null;
    is_active: boolean;
    is_default: boolean;
    user_ids?: number[];
}

export interface CustomerAddress {
    street: string | null;
    number: string | null;
    complement: string | null;
    district: string | null;
    city: string | null;
    state: string | null;
    zipcode: string | null;
}

export interface Customer {
    id: number;
    name: string;
    document: string | null;
    email: string | null;
    phone: string | null;
    contact_name: string | null;
    address: CustomerAddress;
    is_active: boolean;
}

export interface TenantUser {
    id: number;
    name: string;
    email: string;
    customer_id: number | null;
    department_ids: number[];
    roles: string[];
    permissions: string[];
}

export interface SlaPolicy {
    id: number;
    name: string;
    criteria: string | null;
    priority: TicketPriority | null;
    first_response_minutes: number;
    resolution_minutes: number;
    is_default: boolean;
    is_active: boolean;
}

export interface SlaTemplate {
    key: string;
    name: string;
    criteria: string;
    priority: TicketPriority;
    first_response_minutes: number;
    resolution_minutes: number;
}
