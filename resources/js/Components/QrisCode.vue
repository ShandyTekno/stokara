<script setup>
import { computed } from 'vue';
import { buildDynamicQrisPayload, qrToSvgData } from '@/utils/qris';

const props = defineProps({
    amount: { type: Number, required: true },
    merchantName: { type: String, default: 'STOKARA' },
    merchantCity: { type: String, default: 'INDONESIA' },
    staticQris: { type: String, default: '' },
    sizeClass: { type: String, default: 'h-44 w-44' },
});

const qris = computed(() =>
    buildDynamicQrisPayload({
        amount: props.amount,
        merchantName: props.merchantName,
        merchantCity: props.merchantCity,
        staticQris: props.staticQris,
    }),
);

const svgData = computed(() => qrToSvgData(qris.value.payload, 3));

defineExpose({ qris });
</script>

<template>
    <div class="inline-flex flex-col items-center">
        <div
            :class="[
                sizeClass,
                'flex items-center justify-center rounded-[var(--radius-card)] border border-[var(--border)] bg-white p-2',
            ]"
        >
            <svg
                :viewBox="svgData.viewBox"
                shape-rendering="crispEdges"
                class="h-full w-full"
                role="img"
                :aria-label="`Kode QRIS nominal ${amount} rupiah`"
            >
                <rect width="100%" height="100%" fill="#FFFFFF" />
                <path :d="svgData.path" fill="#111111" />
            </svg>
        </div>
    </div>
</template>
