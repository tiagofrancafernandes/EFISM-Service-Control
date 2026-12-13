import { describe, expect, it } from 'vitest';
import {
    checklistProgress,
    groupOrders,
    mapsUrl,
    newChecklistItem,
    normalizeChecklist,
    pendingRequiredItems,
    validatePhotoFile,
} from '../../utils/fieldOrders';
import { makeFieldOrder } from '../fixtures';

const NOW = new Date(2026, 11, 12, 10, 0, 0);

function localIso(day: number, hour: number): string {
    return new Date(2026, 11, day, hour, 0, 0).toISOString();
}

function file(type: string, size = 1000): File {
    return new File([new Uint8Array(size)], 'photo', { type });
}

describe('groupOrders', () => {
    it('separates running, due today (overdue included) and upcoming orders, sorted by schedule', () => {
        const orders = [
            makeFieldOrder({ id: 1, status: 'scheduled', scheduled_for: localIso(12, 16) }),
            makeFieldOrder({ id: 2, status: 'scheduled', scheduled_for: localIso(12, 9) }),
            makeFieldOrder({ id: 3, status: 'scheduled', scheduled_for: localIso(10, 9) }),
            makeFieldOrder({ id: 4, status: 'scheduled', scheduled_for: localIso(13, 8) }),
            makeFieldOrder({ id: 5, status: 'pending', scheduled_for: null }),
            makeFieldOrder({ id: 6, status: 'in_progress', scheduled_for: localIso(12, 8) }),
        ];

        const groups = groupOrders(orders, NOW);

        expect(groups.inProgress.map((order) => order.id)).toEqual([6]);
        expect(groups.today.map((order) => order.id)).toEqual([3, 2, 1]);
        expect(groups.upcoming.map((order) => order.id)).toEqual([4, 5]);
    });

    it('ignores finished orders and handles invalid dates as unscheduled', () => {
        const groups = groupOrders(
            [
                makeFieldOrder({ id: 1, status: 'completed' }),
                makeFieldOrder({ id: 2, status: 'cancelled' }),
                makeFieldOrder({ id: 3, status: 'scheduled', scheduled_for: 'not-a-date' }),
            ],
            NOW
        );

        expect(groups.inProgress).toEqual([]);
        expect(groups.today).toEqual([]);
        expect(groups.upcoming.map((order) => order.id)).toEqual([3]);
    });
});

describe('mapsUrl', () => {
    it('builds an encoded maps search link and returns null without an address', () => {
        expect(mapsUrl('Rua A, 10 & B')).toBe(
            'https://www.google.com/maps/search/?api=1&query=Rua%20A%2C%2010%20%26%20B'
        );
        expect(mapsUrl('   ')).toBeNull();
        expect(mapsUrl(null)).toBeNull();
    });
});

describe('checklist helpers', () => {
    it('normalizes missing flags, counts progress and lists required items left', () => {
        const items = normalizeChecklist([
            { id: 'a', label: 'Power off', checked: true, required: true, note: null },
            { id: null, label: 'Test', checked: false, required: true, note: 'x' },
            { label: 'Clean', checked: false } as never,
        ]);

        expect(items[2]).toEqual({ id: null, label: 'Clean', checked: false, required: false, note: null });
        expect(checklistProgress(items)).toEqual({ done: 1, total: 3 });
        expect(pendingRequiredItems(items).map((item) => item.label)).toEqual(['Test']);
        expect(normalizeChecklist(null)).toEqual([]);
    });

    it('creates a trimmed, optional, unchecked item', () => {
        expect(newChecklistItem('  Check cables ')).toEqual({
            id: null,
            label: 'Check cables',
            checked: false,
            required: false,
            note: null,
        });
    });
});

describe('validatePhotoFile', () => {
    it('accepts images within the limits', () => {
        expect(validatePhotoFile(file('image/jpeg'), 0)).toBeNull();
        expect(validatePhotoFile(file('image/webp'), 9)).toBeNull();
    });

    it('rejects other types, files over 10 MB and the 11th photo', () => {
        expect(validatePhotoFile(file('application/pdf'), 0)).toBe('technician.photos.errors.type');
        expect(validatePhotoFile(file('image/png', 10 * 1024 * 1024 + 1), 0)).toBe('technician.photos.errors.size');
        expect(validatePhotoFile(file('image/png'), 10)).toBe('technician.photos.errors.limit');
    });
});
