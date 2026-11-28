<script setup lang="ts">
import {
    Briefcase,
    Car,
    Coins,
    CreditCard,
    Film,
    Gift,
    GraduationCap,
    HeartPulse,
    House,
    Laptop,
    Plane,
    Repeat,
    ShoppingBag,
    ShoppingCart,
    Tag,
    TrendingUp,
    Utensils,
    Zap,
} from 'lucide-vue-next';
import { computed, type Component } from 'vue';

const props = withDefaults(
    defineProps<{
        icon?: string | null;
        /** Used when the stored icon key is unknown, for example from an old backup. */
        name?: string | null;
        size?: 'sm' | 'md' | 'lg';
        /** Draw the glyph alone, without its container. */
        bare?: boolean;
        active?: boolean;
    }>(),
    { icon: null, name: null, size: 'md' },
);

const glyphs: Record<string, Component> = {
    utensils: Utensils,
    car: Car,
    'shopping-bag': ShoppingBag,
    zap: Zap,
    'heart-pulse': HeartPulse,
    film: Film,
    'graduation-cap': GraduationCap,
    gift: Gift,
    'shopping-cart': ShoppingCart,
    home: House,
    repeat: Repeat,
    plane: Plane,
    'credit-card': CreditCard,
    tag: Tag,
    briefcase: Briefcase,
    laptop: Laptop,
    'trending-up': TrendingUp,
    coins: Coins,
};

const byName: Record<string, string> = {
    'food & dining': 'utensils',
    transport: 'car',
    shopping: 'shopping-bag',
    'bills & utilities': 'zap',
    health: 'heart-pulse',
    entertainment: 'film',
    education: 'graduation-cap',
    gift: 'gift',
    groceries: 'shopping-cart',
    rent: 'home',
    subscription: 'repeat',
    travel: 'plane',
    'loans & bnpl': 'credit-card',
    other: 'tag',
    salary: 'briefcase',
    freelance: 'laptop',
    investment: 'trending-up',
};

const glyph = computed(
    () =>
        glyphs[props.icon ?? ''] ??
        glyphs[byName[(props.name ?? '').toLowerCase()] ?? ''] ??
        Tag,
);

const sizes = {
    sm: { box: 'h-9 w-9', glyph: 'h-4 w-4' },
    md: { box: 'h-10 w-10', glyph: 'h-5 w-5' },
    lg: { box: 'h-11 w-11', glyph: 'h-5 w-5' },
};
</script>

<template>
    <component :is="glyph" v-if="bare" />
    <span
        v-else
        class="flex shrink-0 items-center justify-center rounded-xl"
        :class="[sizes[size].box, active ? 'bg-ink text-white' : 'bg-[#F4F4F5] text-ink']"
    >
        <component :is="glyph" :class="sizes[size].glyph" :stroke-width="1.75" />
    </span>
</template>
