<script setup lang="ts">
import { Tag } from 'lucide-vue-next';
import { categoryIcons } from './catalog';

defineProps<{ icon: string | null | undefined }>();
</script>

<template>
    <component :is="categoryIcons[icon ?? ''] ?? Tag" />
</template>
