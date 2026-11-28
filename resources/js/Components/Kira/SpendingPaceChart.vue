<script setup lang="ts">
import { computed, ref } from 'vue';
import { formatRM } from './format';

const props = defineProps<{
    /** Running totals per day; the current series stops at today. */
    current: number[];
    previous: number[];
}>();

const WIDTH = 320;
const HEIGHT = 130;
const TOP = 6;

const days = computed(() => Math.max(props.current.length, props.previous.length, 2));
const peak = computed(() => Math.max(1, ...props.current, ...props.previous));

const x = (index: number) => (index / (days.value - 1)) * WIDTH;
const y = (value: number) => HEIGHT - (value / peak.value) * (HEIGHT - TOP);

const points = (series: number[]) =>
    series.map((value, index) => `${x(index).toFixed(1)},${y(value).toFixed(1)}`).join(' ');

const cursor = ref<number | null>(null);

const track = (event: PointerEvent) => {
    const box = (event.currentTarget as SVGElement).getBoundingClientRect();
    const ratio = (event.clientX - box.left) / box.width;
    cursor.value = Math.max(0, Math.min(days.value - 1, Math.round(ratio * (days.value - 1))));
};

const at = (series: number[]) =>
    cursor.value === null ? series[series.length - 1] : series[cursor.value];

const describe = (value: number | undefined) => (value === undefined ? '—' : formatRM(value));
</script>

<template>
    <figure>
        <figcaption class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 text-xs">
            <span class="flex items-center gap-1.5">
                <span class="h-0.5 w-4 bg-ink" /> This period
                <strong class="tabular-nums">{{ describe(at(current)) }}</strong>
            </span>
            <span class="flex items-center gap-1.5 text-slate-600">
                <span class="w-4 border-t-2 border-dashed border-slate-500" /> Last period
                <strong class="tabular-nums">{{ describe(at(previous)) }}</strong>
            </span>
        </figcaption>
        <svg
            :viewBox="`0 0 ${WIDTH} ${HEIGHT + 2}`"
            class="mt-3 w-full touch-pan-y overflow-visible"
            role="img"
            :aria-label="`Cumulative spending. This period ${describe(current[current.length - 1])}, last period ${describe(previous[previous.length - 1])}.`"
            @pointermove="track"
            @pointerdown="track"
        >
            <line v-for="step in [0, 0.5, 1]" :key="step" x1="0" :x2="WIDTH" :y1="y(peak * step)" :y2="y(peak * step)" stroke="#E2E8F0" stroke-width="1" />
            <polyline :points="points(previous)" fill="none" stroke="#64748B" stroke-width="2" stroke-dasharray="5 4" stroke-linejoin="round" />
            <polyline :points="points(current)" fill="none" stroke="#09090B" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
            <circle v-if="current.length" :cx="x(current.length - 1)" :cy="y(current[current.length - 1])" r="4" fill="#09090B" stroke="#FFFFFF" stroke-width="2" />
            <line v-if="cursor !== null" :x1="x(cursor)" :x2="x(cursor)" y1="0" :y2="HEIGHT" stroke="#09090B" stroke-width="1" />
        </svg>
        <div class="mt-1 flex justify-between text-[11px] text-slate-600">
            <span>Day 1</span>
            <span v-if="cursor !== null" class="font-bold">Day {{ cursor + 1 }}</span>
            <span>Day {{ days }}</span>
        </div>
    </figure>
</template>
