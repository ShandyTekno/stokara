<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import TurnstileWidget from '@/Components/TurnstileWidget.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps({
    status: {
        type: String,
        default: null,
    },
});

const form = useForm({
    email: '',
    cf_turnstile_token: '',
});

const submit = () => {
    form.post(route('password.email'));
};
</script>

<template>
    <GuestLayout>
        <Head title="Lupa Kata Sandi" />

        <div class="mb-5">
            <h2 class="text-[20px] font-semibold tracking-[-0.01em] text-[var(--ink)]">
                Lupa Kata Sandi?
            </h2>
            <p class="mt-1 text-[13px] leading-relaxed text-[var(--ink-2)]">
                Masukkan email akun Anda. Kami akan mengirimkan tautan untuk mengatur ulang kata sandi ke inbox email Anda.
            </p>
        </div>

        <div
            v-if="status"
            class="mb-4 rounded-[var(--radius-control)] border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-[13px] font-medium text-emerald-800"
        >
            {{ status }}
        </div>

        <form class="space-y-4" @submit.prevent="submit">
            <div>
                <label for="email" class="field-label">Email terdaftar</label>
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    inputmode="email"
                    required
                    autofocus
                    autocomplete="username"
                    class="field-input block min-h-[44px] w-full py-2.5 text-base sm:text-sm"
                    placeholder="nama@gmail.com"
                />
                <InputError class="mt-1" :message="form.errors.email" />
            </div>

            <TurnstileWidget v-model="form.cf_turnstile_token" :error="form.errors.cf_turnstile_token" />

            <button
                type="submit"
                :disabled="form.processing"
                class="btn-primary min-h-[46px] w-full justify-center text-[14px]"
            >
                {{ form.processing ? 'Mengirim tautan...' : 'Kirim Tautan Reset Sandi' }}
            </button>
        </form>

        <div class="mt-6 border-t border-[var(--border)] pt-4 text-center text-[13px] text-[var(--ink-2)]">
            Ingat kata sandi Anda?
            <Link :href="route('login')" class="font-medium text-[var(--accent)] hover:underline">
                Kembali ke halaman masuk
            </Link>
        </div>
    </GuestLayout>
</template>
