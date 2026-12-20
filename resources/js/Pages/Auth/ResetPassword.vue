<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    email: {
        type: String,
        required: true,
    },
    token: {
        type: String,
        required: true,
    },
});

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const showPassword = ref(false);
const showPasswordConfirm = ref(false);

const submit = () => {
    form.post(route('password.store'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Atur Ulang Kata Sandi" />

        <div class="mb-5">
            <h2 class="text-[20px] font-semibold tracking-[-0.01em] text-[var(--ink)]">
                Buat Kata Sandi Baru
            </h2>
            <p class="mt-1 text-[13px] text-[var(--ink-2)]">
                Masukkan kata sandi baru yang kuat untuk mengamankan akun toko Anda.
            </p>
        </div>

        <form class="space-y-4" @submit.prevent="submit">
            <div>
                <label for="email" class="field-label">Email</label>
                <input
                    id="email"
                    v-model="form.email"
                    type="email"
                    inputmode="email"
                    required
                    autofocus
                    autocomplete="username"
                    class="field-input block min-h-[44px] w-full py-2.5 text-base sm:text-sm"
                />
                <InputError class="mt-1" :message="form.errors.email" />
            </div>

            <div>
                <label for="password" class="field-label">Kata sandi baru</label>
                <div class="relative mt-1.5">
                    <input
                        id="password"
                        v-model="form.password"
                        :type="showPassword ? 'text' : 'password'"
                        required
                        autocomplete="new-password"
                        class="field-input block min-h-[44px] w-full py-2.5 pr-16 text-base sm:text-sm"
                        placeholder="Minimal 8 karakter"
                    />
                    <button
                        type="button"
                        class="absolute inset-y-0 right-0 flex min-w-[54px] items-center justify-center px-3 text-xs font-medium text-[var(--ink-2)] hover:text-[var(--ink)]"
                        @click="showPassword = !showPassword"
                    >
                        {{ showPassword ? 'Tutup' : 'Lihat' }}
                    </button>
                </div>
                <InputError class="mt-1" :message="form.errors.password" />
            </div>

            <div>
                <label for="password_confirmation" class="field-label">Ulangi kata sandi baru</label>
                <div class="relative mt-1.5">
                    <input
                        id="password_confirmation"
                        v-model="form.password_confirmation"
                        :type="showPasswordConfirm ? 'text' : 'password'"
                        required
                        autocomplete="new-password"
                        class="field-input block min-h-[44px] w-full py-2.5 pr-16 text-base sm:text-sm"
                        placeholder="Ketik ulang kata sandi"
                    />
                    <button
                        type="button"
                        class="absolute inset-y-0 right-0 flex min-w-[54px] items-center justify-center px-3 text-xs font-medium text-[var(--ink-2)] hover:text-[var(--ink)]"
                        @click="showPasswordConfirm = !showPasswordConfirm"
                    >
                        {{ showPasswordConfirm ? 'Tutup' : 'Lihat' }}
                    </button>
                </div>
                <InputError class="mt-1" :message="form.errors.password_confirmation" />
            </div>

            <button
                type="submit"
                :disabled="form.processing"
                class="btn-primary min-h-[46px] w-full justify-center text-[14px]"
            >
                {{ form.processing ? 'Menyimpan...' : 'Simpan Kata Sandi Baru' }}
            </button>
        </form>

        <div class="mt-6 border-t border-[var(--border)] pt-4 text-center text-[13px] text-[var(--ink-2)]">
            <Link :href="route('login')" class="font-medium text-[var(--accent)] hover:underline">
                Kembali ke halaman masuk
            </Link>
        </div>
    </GuestLayout>
</template>
