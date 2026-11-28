<script setup lang="ts">
import type { HealthScore } from '@/types/kira';
import { computed } from 'vue';
import FullScreen from './FullScreen.vue';
import { describePillar } from './health';
import ProgressBar from './ProgressBar.vue';

const props = defineProps<{ health: HealthScore }>();

const emit = defineEmits<{ close: [] }>();

const RADIUS = 70;
const circumference = 2 * Math.PI * RADIUS;

const pillars = computed(() =>
    props.health.pillars.map((pillar) => ({ ...pillar, ...describePillar(pillar) })),
);
</script>

<template>
    <FullScreen title="Health Score" @close="emit('close')">
        <section class="card flex flex-col items-center p-6">
            <div class="relative h-44 w-44" role="img" :aria-label="`Health score ${health.score} out of 100, ${health.rating}`">
                <svg viewBox="0 0 160 160" class="h-full w-full -rotate-90">
                    <circle cx="80" cy="80" :r="RADIUS" fill="none" stroke="#F4F4F5" stroke-width="12" />
                    <circle
                        v-if="health.score > 0"
                        cx="80"
                        cy="80"
                        :r="RADIUS"
                        fill="none"
                        stroke="#09090B"
                        stroke-width="12"
                        stroke-linecap="round"
                        :stroke-dasharray="circumference"
                        :stroke-dashoffset="circumference * (1 - health.score / 100)"
                    />
                </svg>
                <div class="absolute inset-0 flex flex-col items-center justify-center">
                    <span class="text-5xl font-extrabold tabular-nums">{{ health.score }}</span>
                    <span class="text-xs font-semibold text-slate-600">out of 100</span>
                </div>
            </div>
            <span
                class="mt-4 rounded-full px-4 py-1.5 text-sm font-bold"
                :class="health.rating === 'Needs Attention' ? 'bg-ink text-white' : 'bg-[#F4F4F5]'"
            >
                {{ health.rating }}
            </span>
            <p v-if="!health.has_history" class="mt-3 text-center text-xs text-slate-600">
                Based on limited data. The score gets more useful as you record income and spending.
            </p>
        </section>

        <article v-for="pillar in pillars" :key="pillar.key" class="card space-y-2 p-4">
            <header class="flex items-baseline justify-between gap-3">
                <h3 class="text-sm font-bold">{{ pillar.label }}</h3>
                <span class="shrink-0 text-sm font-extrabold tabular-nums">{{ pillar.points }}/{{ pillar.max }}</span>
            </header>
            <ProgressBar :value="pillar.points" :max="pillar.max" :label="`${pillar.label} points`" />
            <p class="text-xs text-slate-600">{{ pillar.detail }}</p>
            <p class="rounded-2xl bg-[#F4F4F5] px-3 py-2 text-xs font-semibold">{{ pillar.tip }}</p>
        </article>
    </FullScreen>
</template>
