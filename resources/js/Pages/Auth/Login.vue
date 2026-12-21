<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import TurnstileWidget from '@/Components/TurnstileWidget.vue';
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';

defineProps({
    canResetPassword: Boolean,
    status: String,
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
    cf_turnstile_token: '',
});

const showPassword = ref(false);
const page = usePage();
const site = computed(() => page.props.site ?? {});
const isRememberedStore = computed(() => Boolean(site.value.is_remembered_store));
const sessionError = computed(() => page.props.errors?.email);

const storeLogoFailed = ref(false);
const defaultLogoFailed = ref(false);

watch(
    () => site.value.logo_url,
    () => {
        storeLogoFailed.value = false;
    },
);

const cardLogoSrc = computed(() => {
    if (isRememberedStore.value) {
        return site.value.logo_url && !storeLogoFailed.value ? site.value.logo_url : null;
    }

    return !defaultLogoFailed.value ? '/images/stokara-logo.png' : null;
});

const handleLogoError = () => {
    if (isRememberedStore.value) {
        storeLogoFailed.value = true;
    } else {
        defaultLogoFailed.value = true;
    }
};

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Masuk" />

        <!-- Desktop Form Logo Header -->
        <div class="mb-5 flex items-center gap-3">
            <div
                class="hidden h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-[var(--border)] bg-white p-1.5 shadow-2xs lg:flex"
            >
                <img
                    v-if="cardLogoSrc"
                    :src="cardLogoSrc"
                    :alt="isRememberedStore ? site.store_name : (site.app_name || 'STOKARA')"
                    class="h-full w-full object-contain"
                    @error="handleLogoError"
                />
                <svg
                    v-else
                    class="h-5 w-5 text-[var(--accent)]"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                    stroke-width="1.8"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="M13.5 21v-7.5a.75.75 0 01.75-.75h3a.75.75 0 01.75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349m-16.5 11.65V9.35m0 0a3.001 3.001 0 003.75-.615A2.993 2.993 0 009.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 002.25 1.016c.896 0 1.7-.393 2.25-1.016a3.001 3.001 0 003.75.614m-16.5 0a3.004 3.004 0 01-.621-4.72L4.318 3.44A1.5 1.5 0 015.378 3h13.243a1.5 1.5 0 011.06.44l1.19 1.189a3 3 0 01-.621 4.72m-13.5 8.65h3.75a.75.75 0 00.75-.75V13.5a.75.75 0 00-.75-.75H6.75a.75.75 0 00-.75.75v3.75c0 .415.336.75.75.75z"
                    />
                </svg>
            </div>
            <div class="min-w-0">
                <h2 class="truncate text-[19px] font-semibold tracking-[-0.01em] text-[var(--ink)] sm:text-[20px]">
                    {{ isRememberedStore ? `Masuk ke ${site.store_name}` : 'Masuk ke Akun' }}
                </h2>
                <p class="mt-0.5 text-[13px] text-[var(--ink-2)]">
                    Gunakan email dan kata sandi admin atau kasir.
                </p>
            </div>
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
                    inputmode="email"
                    required
                    autofocus
                    autocomplete="username"
                    class="field-input block min-h-[44px] w-full py-2.5 text-base sm:text-sm"
                    placeholder="nama@toko.com"
                />
                <InputError class="mt-1" :message="form.errors.email || sessionError" />
            </div>

            <div>
                <div class="flex items-center justify-between gap-2">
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
                        class="field-input block min-h-[44px] w-full py-2.5 pr-16 text-base sm:text-sm"
                        placeholder="Masukkan kata sandi"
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

            <label class="flex min-h-[36px] cursor-pointer items-center gap-2.5 text-[13px] text-[var(--ink-2)]">
                <input
                    v-model="form.remember"
                    type="checkbox"
                    class="h-4 w-4 rounded-[4px] border-[var(--border-strong)] text-[var(--accent)] focus:ring-[var(--accent)]"
                />
                <span>Ingat sesi saya di perangkat ini</span>
            </label>

            <TurnstileWidget v-model="form.cf_turnstile_token" :error="form.errors.cf_turnstile_token" />

            <button
                type="submit"
                :disabled="form.processing"
                class="btn-primary mt-2 min-h-[46px] w-full justify-center text-[15px] sm:h-11 sm:text-[14px]"
            >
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
