<script setup>
import { nextTick, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ChatMessageContent from '@/Components/ChatMessageContent.vue';
import ConfirmModal from '@/Components/ConfirmModal.vue';
import InputError from '@/Components/InputError.vue';

const props = defineProps({
    mode: String,
    model: String,
    conversations: Array,
    conversation: Object,
    messages: Array,
    suggestions: Array,
    limits: Object,
});

const form = useForm({ message: '', conversation_id: null });
const pending = ref(null);
const scroller = ref(null);
const showHistory = ref(false);

function scrollDown() {
    nextTick(() => {
        if (scroller.value) scroller.value.scrollTop = scroller.value.scrollHeight;
    });
}

watch(() => [props.messages.length, pending.value], scrollDown);
onMounted(scrollDown);

function send(text) {
    const message = (text ?? form.message).trim();
    if (!message || form.processing) return;

    form.message = message;
    form.conversation_id = props.conversation?.id ?? null;
    pending.value = message;

    form.post(route('ai.assistant.send'), {
        preserveScroll: true,
        showProgress: false,
        onSuccess: () => form.reset('message'),
        onFinish: () => (pending.value = null),
    });
}

const deleting = ref(null);
const deleteProcessing = ref(false);

function confirmDelete() {
    router.delete(route('ai.assistant.destroy', deleting.value.id), {
        onStart: () => (deleteProcessing.value = true),
        onFinish: () => {
            deleteProcessing.value = false;
            deleting.value = null;
        },
    });
}
</script>

<template>
    <Head title="AI Assistant" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-[20px] font-semibold tracking-[-0.01em] text-[var(--ink)]">AI Assistant</h1>
        </template>

        <div class="space-y-4">
            <div class="grid gap-4 lg:grid-cols-4">
                <aside class="lg:col-span-1">
                    <div class="flex items-center justify-between gap-2 lg:block">
                        <Link
                            :href="route('ai.assistant')"
                            class="btn-primary w-full justify-center"
                        >
                            + Percakapan baru
                        </Link>
                        <button
                            type="button"
                            class="btn-secondary lg:hidden"
                            @click="showHistory = !showHistory"
                        >
                            Riwayat
                        </button>
                    </div>

                    <div :class="[showHistory ? 'block' : 'hidden', 'mt-3 lg:block']">
                        <p class="mb-2 text-[11px] font-medium uppercase tracking-[0.06em] text-[var(--ink-3)]">Riwayat percakapan</p>
                        <p v-if="!conversations.length" class="surface-card p-3 text-sm text-[var(--ink-3)]">
                            Belum ada percakapan.
                        </p>
                        <ul v-else class="max-h-[calc(100dvh-13rem)] space-y-1.5 overflow-y-auto pr-1">
                            <li
                                v-for="c in conversations"
                                :key="c.id"
                                :class="[
                                    'group flex items-center gap-2 rounded-[6px] border px-3 py-2 text-sm transition-colors',
                                    conversation?.id === c.id
                                        ? 'border-[var(--accent)] bg-[var(--accent-soft)]'
                                        : 'border-[var(--border)] bg-[var(--surface)] hover:bg-[var(--surface-2)]',
                                ]"
                            >
                                <Link :href="route('ai.assistant.show', c.id)" class="min-w-0 flex-1">
                                    <p class="truncate font-medium text-[var(--ink)]">{{ c.title }}</p>
                                    <p class="text-xs text-[var(--ink-3)]">{{ c.time }}</p>
                                </Link>
                                <button
                                    type="button"
                                    class="text-[var(--ink-3)] hover:text-[var(--danger)]"
                                    title="Hapus percakapan"
                                    @click="deleting = c"
                                >
                                    ✕
                                </button>
                            </li>
                        </ul>
                    </div>
                </aside>

                <section class="surface-card flex h-[calc(100dvh-7.5rem)] min-h-[28rem] flex-col overflow-hidden lg:col-span-3">
                    <div ref="scroller" class="flex-1 space-y-4 overflow-y-auto p-4 sm:p-6">
                        <div v-if="!messages.length && !pending" class="mx-auto max-w-xl py-8 text-center">
                            <h3 class="text-[16px] font-semibold text-[var(--ink)]">Tanya apa saja tentang stok toko Anda</h3>
                            <p class="mt-1 text-sm text-[var(--ink-2)]">
                                Jawaban memakai data aktual toko Anda. Bila data belum cukup, asisten akan mengatakannya.
                            </p>
                        </div>

                        <div
                            v-for="m in messages"
                            :key="m.id"
                            :class="['flex', m.role === 'user' ? 'justify-end' : 'justify-start']"
                        >
                            <div
                                :class="[
                                    'max-w-[85%] text-sm',
                                    m.role === 'user'
                                        ? 'rounded-[8px] bg-[var(--surface-2)] px-4 py-2.5 text-[var(--ink)]'
                                        : 'px-1 py-1 text-[var(--ink)]',
                                ]"
                            >
                                <span
                                    v-if="m.is_simulation"
                                    class="mb-1 inline-block rounded-[4px] bg-[var(--warn-soft)] px-1.5 py-0.5 text-[10px] font-medium uppercase text-[var(--warn)]"
                                >
                                    Simulasi
                                </span>
                                <ChatMessageContent :text="m.content" />
                                <p class="mt-1 text-[11px] text-[var(--ink-3)]">{{ m.time }}</p>
                            </div>
                        </div>

                        <div v-if="pending" class="flex justify-end">
                            <div class="max-w-[85%] rounded-[8px] bg-[var(--surface-2)] px-4 py-2.5 text-sm text-[var(--ink)]">
                                <ChatMessageContent :text="pending" />
                            </div>
                        </div>
                        <div v-if="form.processing" class="flex justify-start">
                            <div class="flex items-center gap-2.5 py-1 text-sm text-[var(--ink-2)]">
                                <svg
                                    class="h-4 w-4 animate-spin text-[var(--accent)]"
                                    xmlns="http://www.w3.org/2000/svg"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                >
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                                </svg>
                                <span>Menyusun jawaban dari data stok...</span>
                            </div>
                        </div>
                    </div>

                    <form class="border-t border-[var(--border)] bg-[var(--surface)] p-3 sm:p-4" @submit.prevent="send()">
                        <div v-if="!messages.length && !pending && suggestions.length" class="mb-2.5 flex flex-wrap gap-1.5">
                            <button
                                v-for="s in suggestions.slice(0, 3)"
                                :key="s"
                                type="button"
                                :disabled="form.processing"
                                class="rounded-[6px] border border-[var(--border)] bg-[var(--surface)] px-2.5 py-1 text-xs font-medium text-[var(--ink-2)] transition-colors hover:border-[var(--border-strong)] hover:bg-[var(--surface-2)] hover:text-[var(--ink)] disabled:opacity-50"
                                @click="send(s)"
                            >
                                {{ s }}
                            </button>
                        </div>
                        <InputError class="mb-2" :message="form.errors.message || form.errors.conversation_id" />
                        <div class="flex items-end gap-2">
                            <textarea
                                v-model="form.message"
                                rows="2"
                                :maxlength="limits.max_length"
                                :disabled="form.processing"
                                placeholder="Tulis pertanyaan tentang stok atau penjualan... (Enter untuk kirim)"
                                class="field-input block w-full resize-none disabled:bg-[var(--surface-2)]"
                                @keydown.enter.exact.prevent="send()"
                            />
                            <button
                                type="submit"
                                :disabled="form.processing || !form.message.trim()"
                                class="btn-primary shrink-0 px-5 py-2.5"
                            >
                                <svg
                                    v-if="form.processing"
                                    class="h-4 w-4 animate-spin"
                                    xmlns="http://www.w3.org/2000/svg"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                >
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                                </svg>
                                <span>{{ form.processing ? 'Memproses...' : 'Kirim' }}</span>
                            </button>
                        </div>
                        <p class="mt-2 text-xs text-[var(--ink-3)]">
                            <template v-if="mode === 'live'">
                                Untuk menjawab, ringkasan data toko (nama barang, stok, dan angka penjualan) dikirim ke
                                Google Gemini. Email dan kata sandi tidak dikirim. AI bisa keliru, jadi cek angka penting di
                                menu Laporan.
                            </template>
                            <template v-else>
                                Jawaban disusun berdasarkan data stok dan penjualan aktual toko Anda.
                            </template>
                        </p>
                    </form>
                </section>
            </div>
        </div>

        <ConfirmModal
            :show="!!deleting"
            title="Hapus percakapan?"
            :message="deleting ? `Percakapan “${deleting.title}” beserta seluruh pesannya akan dihapus.` : ''"
            :processing="deleteProcessing"
            @close="deleting = null"
            @confirm="confirmDelete"
        />
    </AuthenticatedLayout>
</template>
