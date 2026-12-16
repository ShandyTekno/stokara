<script setup>
import { computed } from 'vue';

const props = defineProps({
    title: { type: String, required: true },
    value: { type: [String, Number], required: true },
    hint: { type: String, default: '' },
    tone: { type: String, default: 'neutral' },
});

// DESIGN.md §2 & §6: All numbers use --ink; only 'red' (Habis) uses --danger when > 0
const isDangerActive = computed(() => {
    if (props.tone !== 'red') {
        return false;
    }
    const numeric = Number(String(props.value).replace(/[^0-9.-]/g, ''));
    return Number.isFinite(numeric) && numeric > 0;
});
</script>

<template>
    <div class="surface-card p-3 sm:p-4">
        <p class="text-[12px] font-medium text-[var(--ink-2)]">{{ title }}</p>
        <p
            :class="[
                'mt-1.5 font-mono text-[26px] font-semibold leading-tight tracking-tight [font-variant-numeric:tabular-nums]',
                isDangerActive ? 'text-[var(--danger)]' : 'text-[var(--ink)]',
            ]"
        >
            {{ value }}
        </p>
        <p v-if="hint" class="mt-1 text-[13px] text-[var(--ink-3)]">
            {{ hint }}
        </p>
    </div>
</template>
