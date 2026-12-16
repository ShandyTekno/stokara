<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

defineProps({ reports: Array });
</script>

<template>
    <Head title="Laporan" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-[20px] font-semibold tracking-[-0.01em] text-[var(--ink)]">Laporan</h1>
        </template>

        <!-- DESIGN.md §6: Vertical list, no 3-column card grid, no left border stripe -->
        <div class="surface-card divide-y divide-[var(--border)]">
            <div
                v-for="r in reports"
                :key="r.slug"
                class="flex flex-col justify-between gap-3 px-4 py-3.5 transition-colors duration-150 hover:bg-[var(--surface-2)] sm:flex-row sm:items-center"
            >
                <div class="min-w-0">
                    <h2 class="text-[15px] font-semibold text-[var(--ink)]">{{ r.label }}</h2>
                    <p class="mt-0.5 text-[13px] text-[var(--ink-2)]">{{ r.description }}</p>
                </div>
                <Link
                    :href="route('reports.show', { type: r.slug })"
                    class="btn-secondary shrink-0 self-start sm:self-center"
                >
                    Buka
                </Link>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
