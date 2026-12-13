import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { mountWithApp } from '../helpers';
import SignaturePad from '../../components/technician/SignaturePad.vue';

const PNG = 'data:image/png;base64,iVBORw0KGgo=';

function fakeContext() {
    return {
        setTransform: vi.fn(),
        clearRect: vi.fn(),
        fillRect: vi.fn(),
        beginPath: vi.fn(),
        moveTo: vi.fn(),
        lineTo: vi.fn(),
        stroke: vi.fn(),
    };
}

describe('SignaturePad', () => {
    let context: ReturnType<typeof fakeContext>;
    let toDataURL: ReturnType<typeof vi.fn>;

    beforeEach(() => {
        context = fakeContext();
        toDataURL = vi.fn(() => PNG);

        vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(context as never);
        vi.spyOn(HTMLCanvasElement.prototype, 'toDataURL').mockImplementation(toDataURL);
    });

    afterEach(() => vi.restoreAllMocks());

    function draw(wrapper: ReturnType<typeof mountWithApp>, points: Array<[number, number]>, pointerId = 1) {
        const canvas = wrapper.get('[data-test="signature-canvas"]');
        const [first, ...rest] = points;

        canvas.element.dispatchEvent(
            new PointerEvent('pointerdown', { pointerId, clientX: first[0], clientY: first[1], bubbles: true })
        );

        for (const [x, y] of rest) {
            canvas.element.dispatchEvent(
                new PointerEvent('pointermove', { pointerId, clientX: x, clientY: y, bubbles: true })
            );
        }

        canvas.element.dispatchEvent(new PointerEvent('pointerup', { pointerId, bubbles: true }));
    }

    function lastChange(wrapper: ReturnType<typeof mountWithApp>): unknown {
        const events = wrapper.emitted('change') ?? [];

        return events[events.length - 1]?.[0];
    }

    it('starts empty with the actions disabled and exports nothing', () => {
        const wrapper = mountWithApp(SignaturePad);

        expect(wrapper.get('[data-test="signature-clear"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-test="signature-undo"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-test="signature-redo"]').attributes('disabled')).toBeDefined();
        expect((wrapper.vm as unknown as { toDataUrl: () => string | null }).toDataUrl()).toBeNull();
    });

    it('draws a stroke (touch/mouse via pointer events) and emits the PNG data URI', async () => {
        const wrapper = mountWithApp(SignaturePad);

        draw(wrapper, [
            [10, 10],
            [40, 30],
            [80, 20],
        ]);
        await wrapper.vm.$nextTick();

        expect(lastChange(wrapper)).toBe(PNG);
        expect(toDataURL).toHaveBeenCalledWith('image/png');
        expect(context.moveTo).toHaveBeenCalled();
        expect(context.stroke).toHaveBeenCalled();
        expect(wrapper.get('[data-test="signature-clear"]').attributes('disabled')).toBeUndefined();
    });

    it('treats a single tap as a dot', async () => {
        const wrapper = mountWithApp(SignaturePad);

        draw(wrapper, [[5, 5]]);
        await wrapper.vm.$nextTick();

        expect(lastChange(wrapper)).toBe(PNG);
        expect(context.lineTo).toHaveBeenCalledWith(5.01, 5.01);
    });

    it('ignores a second pointer while one is drawing', async () => {
        const wrapper = mountWithApp(SignaturePad);
        const canvas = wrapper.get('[data-test="signature-canvas"]').element;

        canvas.dispatchEvent(new PointerEvent('pointerdown', { pointerId: 1, clientX: 1, clientY: 1 }));
        canvas.dispatchEvent(new PointerEvent('pointerdown', { pointerId: 2, clientX: 50, clientY: 50 }));
        canvas.dispatchEvent(new PointerEvent('pointerup', { pointerId: 2 }));

        expect(wrapper.emitted('change')).toBeUndefined();

        canvas.dispatchEvent(new PointerEvent('pointerup', { pointerId: 1 }));

        expect(wrapper.emitted('change')).toHaveLength(1);
    });

    it('clears the pad and emits null', async () => {
        const wrapper = mountWithApp(SignaturePad);

        draw(wrapper, [
            [1, 1],
            [20, 20],
        ]);
        await wrapper.vm.$nextTick();
        await wrapper.get('[data-test="signature-clear"]').trigger('click');

        expect(lastChange(wrapper)).toBeNull();
        expect(wrapper.get('[data-test="signature-clear"]').attributes('disabled')).toBeDefined();
    });

    it('undoes and redoes strokes one at a time', async () => {
        const wrapper = mountWithApp(SignaturePad);

        draw(wrapper, [
            [1, 1],
            [20, 20],
        ]);
        draw(wrapper, [
            [30, 30],
            [40, 10],
        ]);
        await wrapper.vm.$nextTick();

        await wrapper.get('[data-test="signature-undo"]').trigger('click');

        expect(lastChange(wrapper)).toBe(PNG);
        expect(wrapper.get('[data-test="signature-redo"]').attributes('disabled')).toBeUndefined();

        await wrapper.get('[data-test="signature-undo"]').trigger('click');

        expect(lastChange(wrapper)).toBeNull();

        await wrapper.get('[data-test="signature-redo"]').trigger('click');

        expect(lastChange(wrapper)).toBe(PNG);

        draw(wrapper, [
            [2, 2],
            [3, 3],
        ]);
        await wrapper.vm.$nextTick();

        expect(wrapper.get('[data-test="signature-redo"]').attributes('disabled')).toBeDefined();
    });

    it('does not draw when disabled', async () => {
        const wrapper = mountWithApp(SignaturePad, { props: { disabled: true } });

        draw(wrapper, [
            [1, 1],
            [9, 9],
        ]);

        expect(wrapper.emitted('change')).toBeUndefined();
    });

    it('does not emit an image when the canvas cannot export PNG', async () => {
        toDataURL.mockReturnValue('data:,');

        const wrapper = mountWithApp(SignaturePad);

        draw(wrapper, [
            [1, 1],
            [9, 9],
        ]);
        await wrapper.vm.$nextTick();

        expect(lastChange(wrapper)).toBeNull();
    });

    it('marks the canvas as invalid', () => {
        const wrapper = mountWithApp(SignaturePad, { props: { invalid: true } });

        expect(wrapper.get('[data-test="signature-canvas"]').attributes('aria-invalid')).toBe('true');
        expect(wrapper.get('[data-test="signature-canvas"]').classes()).toContain('border-red-500');
    });
});
