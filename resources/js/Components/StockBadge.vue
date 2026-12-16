<script setup>
import { computed } from 'vue';

const props = defineProps({ status: { type: String, required: true } });

// DESIGN.md §6: Small pill 12px, padding 2px 8px, soft semantic bg, no dot, no animation
const map = {
    aman: {
        label: 'Aman',
        badge: 'bg-[var(--ok-soft)] text-[var(--ok)]',
    },
    menipis: {
        label: 'Menipis',
        badge: 'bg-[var(--warn-soft)] text-[var(--warn)]',
    },
    habis: {
        label: 'Habis',
        badge: 'bg-[var(--danger-soft)] text-[var(--danger)]',
    },
};
const cfg = computed(() => map[props.status] ?? map.aman);
</script>

<template>
    <span :class="['inline-flex items-center rounded-full px-2 py-0.5 text-[12px] font-medium', cfg.badge]">
        {{ cfg.label }}
    </span>
</template>
