import type { ChecklistItem, FieldServiceOrder, ServicePhotoKind } from '../types/api';

export const ALLOWED_PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
export const MAX_PHOTO_BYTES = 10 * 1024 * 1024;
export const MAX_PHOTOS_PER_KIND = 10;
export const MAX_CHECKLIST_ITEMS = 50;

export interface OrderGroups {
    inProgress: FieldServiceOrder[];
    today: FieldServiceOrder[];
    upcoming: FieldServiceOrder[];
}

function startOfDay(moment: Date): number {
    return new Date(moment.getFullYear(), moment.getMonth(), moment.getDate()).getTime();
}

function scheduledTime(order: FieldServiceOrder): number {
    if (order.scheduled_for === null) {
        return Number.MAX_SAFE_INTEGER;
    }

    const time = new Date(order.scheduled_for).getTime();

    if (Number.isNaN(time)) {
        return Number.MAX_SAFE_INTEGER;
    }

    return time;
}

function bySchedule(first: FieldServiceOrder, second: FieldServiceOrder): number {
    return scheduledTime(first) - scheduledTime(second);
}

/**
 * Splits the technician's active orders: running ones first, then everything due today (overdue included), then
 * the rest. Unscheduled and future orders land in `upcoming`.
 */
export function groupOrders(orders: FieldServiceOrder[], now: Date = new Date()): OrderGroups {
    const endOfToday = startOfDay(now) + 24 * 60 * 60 * 1000;
    const groups: OrderGroups = { inProgress: [], today: [], upcoming: [] };

    for (const order of orders) {
        if (order.status === 'in_progress') {
            groups.inProgress.push(order);

            continue;
        }

        if (order.status === 'completed' || order.status === 'cancelled') {
            continue;
        }

        if (scheduledTime(order) < endOfToday) {
            groups.today.push(order);

            continue;
        }

        groups.upcoming.push(order);
    }

    groups.inProgress.sort(bySchedule);
    groups.today.sort(bySchedule);
    groups.upcoming.sort(bySchedule);

    return groups;
}

export function mapsUrl(address: string | null): string | null {
    const trimmed = address?.trim() ?? '';

    if (trimmed === '') {
        return null;
    }

    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(trimmed)}`;
}

export function newChecklistItem(label: string): ChecklistItem {
    return { id: null, label: label.trim(), checked: false, required: false, note: null };
}

export function normalizeChecklist(items: ChecklistItem[] | null | undefined): ChecklistItem[] {
    return (items ?? []).map((item) => ({
        id: item.id ?? null,
        label: item.label,
        checked: item.checked === true,
        required: item.required === true,
        note: item.note ?? null,
    }));
}

export function pendingRequiredItems(items: ChecklistItem[]): ChecklistItem[] {
    return items.filter((item) => item.required && !item.checked);
}

export function checklistProgress(items: ChecklistItem[]): { done: number; total: number } {
    return { done: items.filter((item) => item.checked).length, total: items.length };
}

/**
 * Client side photo checks, mirroring the API (type, 10 MB, 10 photos per kind). Returns an i18n key or null.
 */
export function validatePhotoFile(file: File, currentCount: number): string | null {
    if (!ALLOWED_PHOTO_TYPES.includes(file.type)) {
        return 'technician.photos.errors.type';
    }

    if (file.size > MAX_PHOTO_BYTES) {
        return 'technician.photos.errors.size';
    }

    if (currentCount >= MAX_PHOTOS_PER_KIND) {
        return 'technician.photos.errors.limit';
    }

    return null;
}

export function photoLabelKey(kind: ServicePhotoKind): string {
    return `technician.photos.${kind}`;
}

export function isNetworkFailure(error: unknown): boolean {
    return error instanceof TypeError;
}
