<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';

const props = defineProps({
    modelValue: { type: String, default: '' },
    error: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue']);
const page = usePage();
const siteKey = computed(() => page.props.site?.turnstile_site_key ?? null);
const container = ref(null);
let widgetId = null;

function renderWidget() {
    if (!siteKey.value || !container.value || !window.turnstile) {
        return;
    }
    if (widgetId !== null) {
        window.turnstile.reset(widgetId);
        return;
    }
    widgetId = window.turnstile.render(container.value, {
        sitekey: siteKey.value,
        callback: (token) => emit('update:modelValue', token),
        'expired-callback': () => emit('update:modelValue', ''),
        'error-callback': () => emit('update:modelValue', ''),
    });
}

onMounted(() => {
    if (!siteKey.value) {
        return;
    }
    if (window.turnstile) {
        renderWidget();
        return;
    }
    const existing = document.querySelector('script[data-cf-turnstile]');
    if (existing) {
        existing.addEventListener('load', renderWidget, { once: true });
        return;
    }
    const script = document.createElement('script');
    script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
    script.async = true;
    script.defer = true;
    script.dataset.cfTurnstile = '1';
    script.addEventListener('load', renderWidget, { once: true });
    document.head.appendChild(script);
});

onBeforeUnmount(() => {
    if (widgetId !== null && window.turnstile) {
        try {
            window.turnstile.remove(widgetId);
        } catch {
            // ignore cleanup errors
        }
    }
});
</script>

<template>
    <div v-if="siteKey" class="space-y-1">
        <div ref="container" class="min-h-[65px]" />
        <p v-if="error" class="text-xs font-medium text-red-600">{{ error }}</p>
    </div>
</template>
