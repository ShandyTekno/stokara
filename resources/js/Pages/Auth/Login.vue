<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import { computed, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

defineProps({
    canResetPassword: Boolean,
    status: String,
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const showPassword = ref(false);
const page = usePage();
const sessionError = computed(() => page.props.errors?.email);

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Masuk" />

        <div class="mb-6">
            <h2 class="text-[20px] font-semibold tracking-[-0.01em] text-[var(--ink)]">
                Masuk ke Akun
            </h2>
            <p class="mt-1 text-[13px] text-[var(--ink-2)]">
                Gunakan email dan kata sandi admin atau kasir untuk memulai.
            </p>
        </div>

        <div
            v-if="status"
            class="mb-4 rounded-[var(--radius-control)] border border-[var(--accent)] bg-[var(--accent-soft)] px-3 py-2 text-[13px] font-medium text-[var(--accent)]"
        >
            {{ status }}
        </div>

        <form class="space-y-4" @submit.prevent="submit">
            <div>
                <label for="email" class="field-label">Email</label>
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    required
                    autofocus
                    autocomplete="username"
                    class="field-input block w-full py-2.5"
                    placeholder="nama@toko.com"
                />
                <InputError class="mt-1" :message="form.errors.email || sessionError" />
            </div>

            <div>
                <div class="flex items-center justify-between">
                    <label for="password" class="field-label mb-0">Kata sandi</label>
                    <Link
                        v-if="canResetPassword"
                        :href="route('password.request')"
                        class="text-xs font-medium text-[var(--accent)] hover:underline"
                    >
                        Lupa kata sandi?
                    </Link>
                </div>
                <div class="relative mt-1.5">
                    <input
                        id="password"
                        v-model="form.password"
                        :type="showPassword ? 'text' : 'password'"
                        required
                        autocomplete="current-password"
                        class="field-input block w-full py-2.5 pr-16"
                        placeholder="Masukkan kata sandi"
                    />
                    <button
                        type="button"
                        class="absolute inset-y-0 right-0 px-3 text-xs font-medium text-[var(--ink-2)] hover:text-[var(--ink)]"
                        @click="showPassword = !showPassword"
                    >
                        {{ showPassword ? 'Tutup' : 'Lihat' }}
                    </button>
                </div>
                <InputError class="mt-1" :message="form.errors.password" />
            </div>

            <label class="flex items-center gap-2 text-[13px] text-[var(--ink-2)]">
                <input
                    v-model="form.remember"
                    type="checkbox"
                    class="rounded-[4px] border-[var(--border-strong)] text-[var(--accent)] focus:ring-[var(--accent)]"
                />
                <span>Ingat sesi saya di perangkat ini</span>
            </label>

            <button type="submit" :disabled="form.processing" class="btn-primary mt-2 h-11 w-full justify-center text-[14px]">
                {{ form.processing ? 'Memproses...' : 'Masuk' }}
            </button>
        </form>

        <div class="mt-6 border-t border-[var(--border)] pt-4 text-center text-[13px] text-[var(--ink-2)]">
            Belum punya akun toko?
            <Link :href="route('register')" class="font-medium text-[var(--accent)] hover:underline">
                Daftar pemilik toko
            </Link>
        </div>
    </GuestLayout>
</template>
