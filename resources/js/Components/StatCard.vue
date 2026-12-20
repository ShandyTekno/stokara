<script setup>
import { computed } from 'vue';

const props = defineProps({
    title: { type: String, required: true },
    value: { type: [String, Number], required: true },
    hint: { type: String, default: '' },
    tone: { type: String, default: 'neutral' },
    icon: { type: String, default: '' },
});

const isDangerActive = computed(() => {
    if (props.tone !== 'red') {
        return false;
    }
    const numeric = Number(String(props.value).replace(/[^0-9.-]/g, ''));
    return Number.isFinite(numeric) && numeric > 0;
});

const iconToneClass = computed(() => {
    if (isDangerActive.value) {
        return 'bg-[var(--danger-soft)] text-[var(--danger)]';
    }
    if (props.tone === 'warn') {
        return 'bg-[var(--warn-soft)] text-[var(--warn)]';
    }
    if (props.tone === 'accent' || props.tone === 'ok') {
        return 'bg-[var(--accent-soft)] text-[var(--accent)]';
    }
    return 'bg-[var(--surface-2)] text-[var(--ink-2)]';
});
</script>

<template>
    <div class="surface-card-interactive p-4">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="text-[12px] font-medium text-[var(--ink-2)]">{{ title }}</p>
                <p
                    :class="[
                        'mt-2 font-mono text-[24px] font-semibold leading-tight tracking-tight [font-variant-numeric:tabular-nums] sm:text-[26px]',
                        isDangerActive ? 'text-[var(--danger)]' : 'text-[var(--ink)]',
                    ]"
                >
                    {{ value }}
                </p>
            </div>

            <div
                v-if="icon"
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-[var(--radius-control)]"
                :class="iconToneClass"
                aria-hidden="true"
            >
                <!-- Cash / Revenue -->
                <svg v-if="icon === 'cash'" class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z" />
                </svg>
                <!-- Profit / Trend -->
                <svg v-else-if="icon === 'trend'" class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18L9 11.25l4.306 4.307a11.95 11.95 0 015.814-5.519l2.74-1.22m0 0l-5.94-2.28m5.94 2.28l-2.28 5.941" />
                </svg>
                <!-- Calendar / Month -->
                <svg v-else-if="icon === 'calendar'" class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                </svg>
                <!-- Alert / Empty stock -->
                <svg v-else-if="icon === 'alert'" class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                </svg>
            </div>
        </div>

        <p v-if="hint" class="mt-2 text-[12px] text-[var(--ink-3)]">
            {{ hint }}
        </p>
    </div>
</template>
