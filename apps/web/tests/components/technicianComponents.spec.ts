import { afterEach, describe, expect, it, vi } from 'vitest';
import { mountWithApp } from '../helpers';
import ChecklistEditor from '../../components/technician/ChecklistEditor.vue';
import OfflineBanner from '../../components/technician/OfflineBanner.vue';
import OrderCard from '../../components/technician/OrderCard.vue';
import OrderStatusBadge from '../../components/technician/OrderStatusBadge.vue';
import PhotoSection from '../../components/technician/PhotoSection.vue';
import type { UploadAttempt } from '../../composables/usePhotoUploads';
import { makeFieldOrder, makePhoto } from '../fixtures';

const items = [
    { id: 'a', label: 'Power off', checked: false, required: true, note: null },
    { id: 'b', label: 'Swap router', checked: true, required: false, note: 'done' },
];

describe('OrderCard and status badge', () => {
    it('links to the order and shows code, customer, address and schedule', () => {
        const wrapper = mountWithApp(OrderCard, { props: { order: makeFieldOrder({ id: 12 }) } });

        expect(wrapper.get('[data-test="order-card"]').attributes('href')).toBe('/technician/orders/12');
        expect(wrapper.text()).toContain('OS-0003');
        expect(wrapper.text()).toContain('ACME');
        expect(wrapper.text()).toContain('Rua das Flores 100');
        expect(wrapper.get('[data-test="order-schedule"]').text()).not.toBe('Not scheduled yet');
    });

    it('says when the order is not scheduled and hides missing customer/address', () => {
        const wrapper = mountWithApp(OrderCard, {
            props: { order: makeFieldOrder({ scheduled_for: null, address: null, customer: null }) },
        });

        expect(wrapper.get('[data-test="order-schedule"]').text()).toBe('Not scheduled yet');
        expect(wrapper.text()).not.toContain('ACME');
    });

    it.each([
        ['pending', 'Pending', 'bg-slate-200'],
        ['scheduled', 'Scheduled', 'bg-sky-100'],
        ['in_progress', 'In progress', 'bg-indigo-100'],
        ['completed', 'Completed', 'bg-emerald-100'],
        ['cancelled', 'Cancelled', 'bg-red-100'],
    ])('renders the %s badge', (status, label, color) => {
        const wrapper = mountWithApp(OrderStatusBadge, { props: { status } });

        expect(wrapper.text()).toBe(label);
        expect(wrapper.classes()).toContain(color);
    });
});

describe('ChecklistEditor', () => {
    it('shows progress and toggles an item emitting the whole updated list', async () => {
        const wrapper = mountWithApp(ChecklistEditor, { props: { items } });

        expect(wrapper.get('[data-test="checklist-progress"]').text()).toBe('1 of 2');

        await wrapper.findAll('[data-test="checklist-check"]')[0].setValue(true);

        const emitted = wrapper.emitted('update')![0][0] as typeof items;

        expect(emitted[0].checked).toBe(true);
        expect(emitted[1]).toEqual(items[1]);
    });

    it('edits a note, removes an item and adds a trimmed new one', async () => {
        const wrapper = mountWithApp(ChecklistEditor, { props: { items } });

        const note = wrapper.findAll('[data-test="checklist-note"]')[0];

        (note.element as HTMLInputElement).value = 'needs a ladder';
        await note.trigger('change');

        expect((wrapper.emitted('update')![0][0] as typeof items)[0].note).toBe('needs a ladder');

        await wrapper.findAll('[data-test="checklist-remove"]')[1].trigger('click');

        expect((wrapper.emitted('update')![1][0] as typeof items).map((item) => item.label)).toEqual(['Power off']);

        await wrapper.get('[data-test="checklist-new"]').setValue('  Test link  ');
        await wrapper.get('form').trigger('submit');

        const added = (wrapper.emitted('update')![2][0] as typeof items).at(-1)!;

        expect(added).toMatchObject({ label: 'Test link', checked: false, required: false });
        expect((wrapper.get('[data-test="checklist-new"]').element as HTMLInputElement).value).toBe('');
    });

    it('does not add a blank item', async () => {
        const wrapper = mountWithApp(ChecklistEditor, { props: { items: [] } });

        expect(wrapper.get('[data-test="checklist-empty"]').exists()).toBe(true);
        expect(wrapper.get('[data-test="checklist-add"]').attributes('disabled')).toBeDefined();

        await wrapper.get('[data-test="checklist-new"]').setValue('   ');
        await wrapper.get('form').trigger('submit');

        expect(wrapper.emitted('update')).toBeUndefined();
    });

    it('is read only when disabled and shows the server error', () => {
        const wrapper = mountWithApp(ChecklistEditor, {
            props: { items, disabled: true, error: 'Required items pending.' },
        });

        expect(wrapper.find('form').exists()).toBe(false);
        expect(wrapper.find('[data-test="checklist-remove"]').exists()).toBe(false);
        expect(wrapper.get('[data-test="checklist-check"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-test="checklist-error"]').text()).toBe('Required items pending.');
    });

    it('stops accepting items at 50', () => {
        const many = Array.from({ length: 50 }, (_, index) => ({ ...items[0], id: String(index) }));
        const wrapper = mountWithApp(ChecklistEditor, { props: { items: many } });

        expect(wrapper.find('form').exists()).toBe(false);
    });
});

describe('PhotoSection', () => {
    function attempt(partial: Partial<UploadAttempt> = {}): UploadAttempt {
        return {
            key: 1,
            kind: 'before',
            file: new File(['x'], 'broken.jpg', { type: 'image/jpeg' }),
            state: 'failed',
            errorKey: null,
            error: { kind: 'network', messageKey: 'errors.network', fieldErrors: {}, serverMessage: null },
            ...partial,
        };
    }

    function files(input: Element, list: File[]): void {
        Object.defineProperty(input, 'files', { value: list, configurable: true });
    }

    it('lists photos and emits view/remove', async () => {
        const wrapper = mountWithApp(PhotoSection, {
            props: { kind: 'before', photos: [makePhoto()], attempts: [], canEdit: true },
        });

        expect(wrapper.text()).toContain('Before');
        expect(wrapper.text()).toContain('1/10');

        await wrapper.get('[data-test="photo-view"]').trigger('click');
        await wrapper.get('[data-test="photo-remove"]').trigger('click');

        expect(wrapper.emitted('view')).toEqual([[40]]);
        expect(wrapper.emitted('remove')).toEqual([[40]]);
    });

    it('offers camera capture and gallery pickers and emits the chosen files', async () => {
        const wrapper = mountWithApp(PhotoSection, {
            props: { kind: 'after', photos: [], attempts: [], canEdit: true },
        });
        const camera = wrapper.get('[data-test="photo-camera"]');
        const picture = new File(['x'], 'cam.jpg', { type: 'image/jpeg' });

        expect(camera.attributes('capture')).toBe('environment');
        expect(camera.attributes('accept')).toBe('image/*');
        expect(wrapper.get('[data-test="photo-gallery"]').attributes('multiple')).toBeDefined();

        files(camera.element, [picture]);
        await camera.trigger('change');

        expect(wrapper.emitted('add')![0][0]).toEqual([picture]);
    });

    it('ignores an empty selection', async () => {
        const wrapper = mountWithApp(PhotoSection, {
            props: { kind: 'after', photos: [], attempts: [], canEdit: true },
        });
        const gallery = wrapper.get('[data-test="photo-gallery"]');

        files(gallery.element, []);
        await gallery.trigger('change');

        expect(wrapper.emitted('add')).toBeUndefined();
    });

    it('shows a failed upload with retry and discard, and only for its own kind', async () => {
        const wrapper = mountWithApp(PhotoSection, {
            props: {
                kind: 'before',
                photos: [],
                attempts: [attempt(), attempt({ key: 2, kind: 'after' })],
                canEdit: true,
            },
        });

        expect(wrapper.findAll('[data-test="photo-attempt"]')).toHaveLength(1);
        expect(wrapper.get('[data-test="attempt-error"]').text()).toContain('Could not reach the server');

        await wrapper.get('[data-test="attempt-retry"]').trigger('click');
        await wrapper.get('[data-test="attempt-discard"]').trigger('click');

        expect(wrapper.emitted('retry')).toEqual([[1]]);
        expect(wrapper.emitted('discard')).toEqual([[1]]);
    });

    it('shows a client side rejection without a retry button', () => {
        const wrapper = mountWithApp(PhotoSection, {
            props: {
                kind: 'before',
                photos: [],
                attempts: [attempt({ error: null, errorKey: 'technician.photos.errors.type' })],
                canEdit: true,
            },
        });

        expect(wrapper.get('[data-test="attempt-error"]').text()).toBe('Only JPEG, PNG or WebP images are accepted.');
        expect(wrapper.find('[data-test="attempt-retry"]').exists()).toBe(false);
    });

    it('hides the pickers when full or read only', () => {
        const full = Array.from({ length: 10 }, (_, index) => makePhoto({ id: index + 1 }));

        expect(
            mountWithApp(PhotoSection, { props: { kind: 'before', photos: full, attempts: [], canEdit: true } })
                .find('[data-test="photo-camera"]')
                .exists()
        ).toBe(false);
        expect(
            mountWithApp(PhotoSection, { props: { kind: 'before', photos: [], attempts: [], canEdit: false } })
                .find('[data-test="photo-camera"]')
                .exists()
        ).toBe(false);
    });
});

describe('OfflineBanner', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('is hidden online and appears when the browser goes offline', async () => {
        const wrapper = mountWithApp(OfflineBanner);

        expect(wrapper.find('[data-test="offline-banner"]').exists()).toBe(false);

        vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false);
        window.dispatchEvent(new Event('offline'));
        await wrapper.vm.$nextTick();

        expect(wrapper.get('[data-test="offline-banner"]').text()).toContain('You are offline');

        vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(true);
        window.dispatchEvent(new Event('online'));
        await wrapper.vm.$nextTick();

        expect(wrapper.find('[data-test="offline-banner"]').exists()).toBe(false);

        wrapper.unmount();
    });
});
