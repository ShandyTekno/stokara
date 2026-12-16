<script setup>
import { computed, ref } from 'vue';
import { formatNumber } from '@/utils/format';

const props = defineProps({
    products: { type: Array, required: true },
    excludeIds: { type: Array, default: () => [] },
    hideEmpty: { type: Boolean, default: false },
    placeholder: { type: String, default: 'Cari nama atau kode barang...' },
});
const emit = defineEmits(['select']);

const term = ref('');
const open = ref(false);

const results = computed(() => {
    const t = term.value.trim().toLowerCase();

    return props.products
        .filter((p) => !props.excludeIds.includes(p.id))
        .filter((p) => !props.hideEmpty || p.stock > 0)
        .filter((p) => !t || p.name.toLowerCase().includes(t) || p.code.toLowerCase().includes(t))
        .slice(0, 8);
});

function pick(product) {
    emit('select', product);
    term.value = '';
    open.value = false;
}

function onEnter() {
    if (results.value.length > 0) {
        pick(results.value[0]);
    }
}
</script>

<template>
    <div class="relative">
        <input
            v-model="term"
            type="search"
            :placeholder="placeholder"
            class="field-input block w-full"
            @focus="open = true"
            @input="open = true"
            @blur="open = false"
            @keydown.enter.prevent="onEnter"
        />
        <ul v-if="open" class="surface-float absolute z-10 mt-1 max-h-72 w-full overflow-auto py-1">
            <li v-if="!results.length" class="px-3 py-2 text-[13px] text-[var(--ink-3)]">Tidak ada barang yang cocok.</li>
            <li
                v-for="p in results"
                :key="p.id"
                class="cursor-pointer px-3 py-2 transition-colors duration-150 hover:bg-[var(--surface-2)]"
                @mousedown.prevent="pick(p)"
            >
                <p class="text-[14px] font-medium text-[var(--ink)]">{{ p.name }}</p>
                <p class="sku-code">{{ p.code }} · stok {{ formatNumber(p.stock) }} {{ p.unit }}</p>
            </li>
        </ul>
    </div>
</template>
