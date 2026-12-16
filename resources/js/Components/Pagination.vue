<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    links: { type: Array, required: true },
    from: { type: Number, default: 0 },
    to: { type: Number, default: 0 },
    total: { type: Number, default: 0 },
});
</script>

<template>
    <div
        v-if="total > 0"
        class="flex flex-col items-center justify-between gap-2 pt-3 text-[13px] text-[var(--ink-2)] sm:flex-row"
    >
        <p class="font-mono text-[12px] text-[var(--ink-3)]">
            Menampilkan {{ from }} sampai {{ to }} dari {{ total }} data
        </p>
        <nav v-if="links.length > 3" class="flex flex-wrap items-center gap-1" aria-label="Halaman">
            <template v-for="(link, i) in links" :key="i">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    preserve-scroll
                    :class="[
                        'inline-flex min-h-[32px] min-w-[32px] items-center justify-center rounded-[6px] border px-2.5 text-[13px] font-medium transition-colors duration-150',
                        link.active
                            ? 'border-[var(--accent)] bg-[var(--accent)] text-white'
                            : 'border-[var(--border)] bg-[var(--surface)] text-[var(--ink-2)] hover:bg-[var(--surface-2)] hover:text-[var(--ink)]',
                    ]"
                    v-html="link.label"
                />
                <span
                    v-else
                    class="inline-flex min-h-[32px] min-w-[32px] items-center justify-center rounded-[6px] border border-[var(--border)] bg-[var(--surface-2)] px-2.5 text-[13px] text-[var(--ink-3)]"
                    v-html="link.label"
                />
            </template>
        </nav>
    </div>
</template>
