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

export interface Category {
    id: number;
    parent_id: number | null;
    name: string;
    description: string | null;
    level: number;
    is_active: boolean;
}

export const SERVICE_ORDER_STATUSES = ['pending', 'scheduled', 'in_progress', 'completed', 'cancelled'] as const;
export type ServiceOrderStatus = (typeof SERVICE_ORDER_STATUSES)[number];

/**
 * Service order as the client sees it: no history, justification, technical report or internal fields.
 */
export interface PortalServiceOrder {
    id: number;
    code: string;
    protocol: string;
    ticket_id: number | null;
    status: ServiceOrderStatus;
    title: string;
    scheduled_for: string | null;
    started_at: string | null;
    completed_at: string | null;
    cancelled_at: string | null;
    created_at: string | null;
}

export interface FaqArticle {
    id: number;
    title: string;
    slug: string;
    summary: string | null;
    content: string;
    category_id: number | null;
    category?: Summary | null;
    published_at: string | null;
}

export interface FaqCategory {
    id: number;
    name: string;
    articles_count: number;
}

/**
 * Response of the public protocol lookup: no description, people, customer or SLA data.
 */
export interface PublicTicketEntry {
    type: string;
    content?: string | null;
    author_kind?: 'client' | 'staff';
    from?: string | null;
    to?: string | null;
    created_at: string | null;
}

export interface PublicTicket {
    protocol: string;
    code: string;
    title: string;
    status: TicketStatus;
    priority: TicketPriority;
    category: string | null;
    created_at: string | null;
    updated_at: string | null;
    resolved_at: string | null;
    closed_at: string | null;
    timeline: PublicTicketEntry[];
}

export type ServicePhotoKind = 'before' | 'after';

export interface ChecklistItem {
    id: string | null;
    label: string;
    checked: boolean;
    required: boolean;
    note: string | null;
}

/**
 * Service order as the technician sees it (staff shape of ServiceOrderResource, 006-01/006-02).
 */
export interface FieldServiceOrder {
    id: number;
    code: string;
    protocol: string;
    ticket_id: number | null;
    customer_id: number | null;
    technician_id: number | null;
    status: ServiceOrderStatus;
    title: string;
    description: string | null;
    address: string | null;
    scheduled_for: string | null;
    started_at: string | null;
    completed_at: string | null;
    cancelled_at: string | null;
    has_signature: boolean;
    client_signer_name: string | null;
    client_signed_at: string | null;
    report_available: boolean;
    technical_report: string | null;
    checklist: ChecklistItem[] | null;
    ticket?: { id: number; code: string; protocol: string; title: string; status: TicketStatus } | null;
    customer?: Summary | null;
    technician?: Summary | null;
    department?: Summary | null;
    created_by?: Summary | null;
    created_at?: string | null;
    /** Staff-only fields (never sent to clients). */
    conversion_justification?: string | null;
    cancellation_reason?: string | null;
}

export interface ServicePhoto extends Attachment {
    kind: ServicePhotoKind | null;
}

export interface DraftPayload {
    technical_report?: string | null;
    checklist?: ChecklistItem[] | null;
}
