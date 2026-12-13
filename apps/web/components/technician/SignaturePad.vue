<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

interface Point {
    x: number;
    y: number;
}

interface Props {
    disabled?: boolean;
    invalid?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    disabled: false,
    invalid: false,
});

const emit = defineEmits<{
    /** PNG data URI of the drawing, or null when the pad is empty. */
    (e: 'change', dataUrl: string | null): void;
}>();

const DEFAULT_WIDTH = 600;
const DEFAULT_HEIGHT = 240;
const MAX_PIXEL_RATIO = 2;

const canvas = ref<HTMLCanvasElement | null>(null);
const strokes = ref<Point[][]>([]);
const redoStack = ref<Point[][]>([]);

let activeStroke: Point[] | null = null;
let activePointerId: number | null = null;
let resizeObserver: ResizeObserver | null = null;

const hasInk = computed(() => strokes.value.length > 0);
const canRedo = computed(() => redoStack.value.length > 0);

function context(): CanvasRenderingContext2D | null {
    return canvas.value?.getContext('2d') ?? null;
}

function pixelRatio(): number {
    return Math.min(window.devicePixelRatio || 1, MAX_PIXEL_RATIO);
}

function drawStroke(ctx: CanvasRenderingContext2D, stroke: Point[]): void {
    if (stroke.length === 0) {
        return;
    }

    ctx.beginPath();
    ctx.moveTo(stroke[0].x, stroke[0].y);

    // A single tap is drawn as a dot.
    if (stroke.length === 1) {
        ctx.lineTo(stroke[0].x + 0.01, stroke[0].y + 0.01);
    }

    for (const point of stroke.slice(1)) {
        ctx.lineTo(point.x, point.y);
    }

    ctx.stroke();
}

function redraw(): void {
    const element = canvas.value;
    const ctx = context();

    if (element === null || ctx === null) {
        return;
    }

    const ratio = pixelRatio();

    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    ctx.clearRect(0, 0, element.width, element.height);
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, element.width, element.height);
    ctx.lineWidth = 2.5;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.strokeStyle = '#0f172a';

    for (const stroke of strokes.value) {
        drawStroke(ctx, stroke);
    }
}

function fitCanvas(): void {
    const element = canvas.value;

    if (element === null) {
        return;
    }

    const ratio = pixelRatio();
    const width = element.clientWidth > 0 ? element.clientWidth : DEFAULT_WIDTH;
    const height = element.clientHeight > 0 ? element.clientHeight : DEFAULT_HEIGHT;

    element.width = Math.round(width * ratio);
    element.height = Math.round(height * ratio);

    redraw();
}

function exportPng(): string | null {
    if (!hasInk.value || canvas.value === null) {
        return null;
    }

    const dataUrl = canvas.value.toDataURL('image/png');

    if (!dataUrl.startsWith('data:image/png')) {
        return null;
    }

    return dataUrl;
}

function notify(): void {
    emit('change', exportPng());
}

function pointFrom(event: PointerEvent): Point {
    const rect = canvas.value?.getBoundingClientRect();

    return { x: event.clientX - (rect?.left ?? 0), y: event.clientY - (rect?.top ?? 0) };
}

function onPointerDown(event: PointerEvent): void {
    if (props.disabled || activePointerId !== null) {
        return;
    }

    event.preventDefault();

    activePointerId = event.pointerId;
    activeStroke = [pointFrom(event)];
    strokes.value = [...strokes.value, activeStroke];
    redoStack.value = [];

    canvas.value?.setPointerCapture?.(event.pointerId);
    redraw();
}

function onPointerMove(event: PointerEvent): void {
    if (activeStroke === null || event.pointerId !== activePointerId) {
        return;
    }

    event.preventDefault();

    activeStroke.push(pointFrom(event));
    redraw();
}

function onPointerEnd(event: PointerEvent): void {
    if (activeStroke === null || event.pointerId !== activePointerId) {
        return;
    }

    activeStroke = null;
    activePointerId = null;

    notify();
}

function clear(): void {
    strokes.value = [];
    redoStack.value = [];
    redraw();
    notify();
}

function undo(): void {
    const last = strokes.value[strokes.value.length - 1];

    if (last === undefined) {
        return;
    }

    redoStack.value = [...redoStack.value, last];
    strokes.value = strokes.value.slice(0, -1);
    redraw();
    notify();
}

function redo(): void {
    const last = redoStack.value[redoStack.value.length - 1];

    if (last === undefined) {
        return;
    }

    strokes.value = [...strokes.value, last];
    redoStack.value = redoStack.value.slice(0, -1);
    redraw();
    notify();
}

onMounted(() => {
    fitCanvas();

    if (typeof ResizeObserver !== 'undefined' && canvas.value !== null) {
        resizeObserver = new ResizeObserver(() => fitCanvas());
        resizeObserver.observe(canvas.value);
    }
});

onBeforeUnmount(() => resizeObserver?.disconnect());

defineExpose({ clear, undo, redo, toDataUrl: exportPng, hasInk });
</script>

<template>
    <div class="space-y-2">
        <canvas
            ref="canvas"
            data-test="signature-canvas"
            role="img"
            :aria-label="$t('technician.signature.canvasLabel')"
            :aria-invalid="invalid"
            :class="[
                'block h-56 w-full touch-none rounded-lg border-2 border-dashed bg-white select-none',
                {
                    'border-slate-300 dark:border-slate-600': !invalid,
                    'border-red-500': invalid,
                    'opacity-60': disabled,
                },
            ]"
            @pointerdown="onPointerDown"
            @pointermove="onPointerMove"
            @pointerup="onPointerEnd"
            @pointercancel="onPointerEnd"
            @pointerleave="onPointerEnd"
        ></canvas>
        <div class="flex gap-2">
            <button
                type="button"
                data-test="signature-undo"
                class="inline-flex min-h-12 flex-1 items-center justify-center gap-2 rounded-lg border border-slate-300 px-3 text-sm font-medium text-slate-700 disabled:opacity-40 dark:border-slate-700 dark:text-slate-200"
                :disabled="disabled || !hasInk"
                @click="undo"
            >
                <iconify-icon icon="tabler:arrow-back-up" class="h-5 w-5" aria-hidden="true"></iconify-icon>
                {{ $t('technician.signature.undo') }}
            </button>
            <button
                type="button"
                data-test="signature-redo"
                class="inline-flex min-h-12 flex-1 items-center justify-center gap-2 rounded-lg border border-slate-300 px-3 text-sm font-medium text-slate-700 disabled:opacity-40 dark:border-slate-700 dark:text-slate-200"
                :disabled="disabled || !canRedo"
                @click="redo"
            >
                <iconify-icon icon="tabler:arrow-forward-up" class="h-5 w-5" aria-hidden="true"></iconify-icon>
                {{ $t('technician.signature.redo') }}
            </button>
            <button
                type="button"
                data-test="signature-clear"
                class="inline-flex min-h-12 flex-1 items-center justify-center gap-2 rounded-lg border border-slate-300 px-3 text-sm font-medium text-slate-700 disabled:opacity-40 dark:border-slate-700 dark:text-slate-200"
                :disabled="disabled || !hasInk"
                @click="clear"
            >
                <iconify-icon icon="tabler:eraser" class="h-5 w-5" aria-hidden="true"></iconify-icon>
                {{ $t('technician.signature.clear') }}
            </button>
        </div>
    </div>
</template>
