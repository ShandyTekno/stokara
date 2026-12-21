<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import TurnstileWidget from '@/Components/TurnstileWidget.vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';

const props = defineProps({
    otpSession: {
        type: Object,
        default: null,
    },
    mailIsLog: {
        type: Boolean,
        default: false,
    },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success);

const form = useForm({
    store_name: '',
    phone: '',
    address: '',
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    website: '',
    cf_turnstile_token: '',
});

const otpForm = useForm({
    email: props.otpSession?.email ?? '',
    otp_code: '',
    website: '',
    cf_turnstile_token: '',
});

const showPassword = ref(false);
const showPasswordConfirm = ref(false);
const resending = ref(false);
const nowUnix = ref(Math.floor(Date.now() / 1000));
let timerId = null;

const isOtpStep = computed(() => Boolean(props.otpSession?.email));

const cooldownSeconds = computed(() => {
    const until = props.otpSession?.cooldown_until ?? 0;
    return Math.max(0, until - nowUnix.value);
});

const expiresMinutesLeft = computed(() => {
    const exp = props.otpSession?.expires_at ?? 0;
    const diff = Math.max(0, exp - nowUnix.value);
    return Math.ceil(diff / 60);
});

watch(
    () => props.otpSession,
    (session) => {
        if (session?.email) {
            otpForm.email = session.email;
            otpForm.clearErrors();
        }
    },
    { immediate: true },
);

onMounted(() => {
    timerId = setInterval(() => {
        nowUnix.value = Math.floor(Date.now() / 1000);
    }, 1000);
});

onBeforeUnmount(() => {
    if (timerId) {
        clearInterval(timerId);
    }
});

const sendOtp = () => {
    form.post(route('register.send-otp'), {
        preserveScroll: true,
        onSuccess: () => {
            otpForm.email = props.otpSession?.email || form.email;
            otpForm.otp_code = '';
        },
    });
};

const verifyOtp = () => {
    otpForm.email = props.otpSession?.email || otpForm.email || form.email;
    otpForm.post(route('register'), {
        preserveScroll: true,
        onFinish: () => {
            if (otpForm.hasErrors) {
                otpForm.otp_code = '';
            }
        },
    });
};

const resendOtp = () => {
    if (cooldownSeconds.value > 0 || resending.value) {
        return;
    }

    resending.value = true;
    router.post(
        route('register.resend-otp'),
        { email: props.otpSession?.email || otpForm.email },
        {
            preserveScroll: true,
            onFinish: () => {
                resending.value = false;
            },
        },
    );
};

const editRegistrationData = () => {
    router.post(
        route('register.reset-otp'),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                otpForm.reset('otp_code');
                otpForm.clearErrors();
            },
        },
    );
};

const handleOtpInput = (event) => {
    const digitsOnly = event.target.value.replace(/\D/g, '').slice(0, 6);
    otpForm.otp_code = digitsOnly;
};
</script>

<template>
    <GuestLayout wide>
        <Head title="Daftar Pemilik Toko" />

        <div class="mb-5">
            <!-- Step Indicator -->
            <div class="mb-4 flex items-center gap-2 text-xs font-medium">
                <span
                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1"
                    :class="!isOtpStep
                        ? 'bg-[var(--accent)] text-white'
                        : 'bg-[var(--accent-soft)] text-[var(--accent)]'"
                >
                    <span>1</span>
                    <span>Identitas Toko</span>
                </span>
                <span class="h-px flex-1 bg-[var(--border)]" />
                <span
                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1"
                    :class="isOtpStep
                        ? 'bg-[var(--accent)] text-white'
                        : 'bg-[var(--surface-2)] text-[var(--ink-2)]'"
                >
                    <span>2</span>
                    <span>Verifikasi Email</span>
                </span>
            </div>

            <h2 class="text-[20px] font-semibold tracking-[-0.01em] text-[var(--ink)]">
                {{ isOtpStep ? 'Masukkan Kode Verifikasi' : 'Daftarkan Toko Baru' }}
            </h2>
            <p class="mt-1 text-[13px] text-[var(--ink-2)]">
                <template v-if="isOtpStep">
                    Kode 6 digit telah dikirim ke
                    <span class="font-medium text-[var(--ink)]">{{ otpSession.email }}</span>.
                </template>
                <template v-else>
                    Lengkapi identitas toko Anda. Akun ini akan menjadi pemilik (Admin) toko.
                </template>
            </p>
        </div>

        <div
            v-if="flashSuccess"
            class="mb-4 rounded-[var(--radius-control)] border border-[var(--accent)] bg-[var(--accent-soft)] px-3 py-2 text-[13px] font-medium text-[var(--accent)]"
        >
            {{ flashSuccess }}
        </div>

        <!-- STEP 1: Store & Owner Identity -->
        <form v-if="!isOtpStep" class="space-y-3.5" @submit.prevent="sendOtp">
            <!-- Honeypot anti-spam (invisible to humans) -->
            <div class="hidden" aria-hidden="true">
                <label for="website">Website</label>
                <input id="website" v-model="form.website" type="text" tabindex="-1" autocomplete="off" />
            </div>

            <div class="grid gap-3.5 sm:grid-cols-2">
                <div>
                    <label for="store_name" class="field-label">Nama toko</label>
                    <input
                        id="store_name"
                        v-model="form.store_name"
                        type="text"
                        required
                        autofocus
                        class="field-input block min-h-[44px] w-full py-2 text-base sm:min-h-[40px] sm:text-sm"
                        placeholder="Contoh: Toko Berkah Jaya"
                    />
                    <InputError class="mt-1" :message="form.errors.store_name" />
                </div>

                <div>
                    <label for="phone" class="field-label">No. HP / WhatsApp</label>
                    <input
                        id="phone"
                        v-model="form.phone"
                        type="tel"
                        inputmode="tel"
                        required
                        autocomplete="tel"
                        class="field-input block min-h-[44px] w-full py-2 text-base sm:min-h-[40px] sm:text-sm"
                        placeholder="081234567890"
                    />
                    <InputError class="mt-1" :message="form.errors.phone" />
                </div>
            </div>

            <div>
                <label for="address" class="field-label">Alamat toko</label>
                <textarea
                    id="address"
                    v-model="form.address"
                    rows="2"
                    required
                    class="field-input block w-full resize-none py-2 text-base sm:text-sm"
                    placeholder="Jl. Merdeka No. 12, Kec. Sukajadi, Kota Bandung"
                />
                <InputError class="mt-1" :message="form.errors.address" />
            </div>

            <div class="border-t border-[var(--border)] pt-3.5">
                <div class="grid gap-3.5 sm:grid-cols-2">
                    <div>
                        <label for="name" class="field-label">Nama lengkap pemilik</label>
                        <input
                            id="name"
                            v-model="form.name"
                            type="text"
                            required
                            autocomplete="name"
                            class="field-input block min-h-[44px] w-full py-2 text-base sm:min-h-[40px] sm:text-sm"
                            placeholder="Nama pemilik toko"
                        />
                        <InputError class="mt-1" :message="form.errors.name" />
                    </div>

                    <div>
                        <label for="email" class="field-label">Email aktif (Gmail)</label>
                        <input
                            id="email"
                            v-model="form.email"
                            type="email"
                            inputmode="email"
                            required
                            autocomplete="username"
                            class="field-input block min-h-[44px] w-full py-2 text-base sm:min-h-[40px] sm:text-sm"
                            placeholder="nama@gmail.com"
                        />
                        <InputError class="mt-1" :message="form.errors.email" />
                    </div>
                </div>
            </div>

            <div class="grid gap-3.5 sm:grid-cols-2">
                <div>
                    <label for="password" class="field-label">Kata sandi</label>
                    <div class="relative">
                        <input
                            id="password"
                            v-model="form.password"
                            :type="showPassword ? 'text' : 'password'"
                            required
                            autocomplete="new-password"
                            class="field-input block min-h-[44px] w-full py-2 pr-14 text-base sm:min-h-[40px] sm:text-sm"
                            placeholder="Min. 8 karakter"
                        />
                        <button
                            type="button"
                            class="absolute inset-y-0 right-0 px-2.5 text-xs font-medium text-[var(--ink-2)] hover:text-[var(--ink)]"
                            @click="showPassword = !showPassword"
                        >
                            {{ showPassword ? 'Tutup' : 'Lihat' }}
                        </button>
                    </div>
                    <InputError class="mt-1" :message="form.errors.password" />
                </div>

                <div>
                    <label for="password_confirmation" class="field-label">Ulangi kata sandi</label>
                    <div class="relative">
                        <input
                            id="password_confirmation"
                            v-model="form.password_confirmation"
                            :type="showPasswordConfirm ? 'text' : 'password'"
                            required
                            autocomplete="new-password"
                            class="field-input block min-h-[44px] w-full py-2 pr-14 text-base sm:min-h-[40px] sm:text-sm"
                            placeholder="Ketik ulang sandi"
                        />
                        <button
                            type="button"
                            class="absolute inset-y-0 right-0 px-2.5 text-xs font-medium text-[var(--ink-2)] hover:text-[var(--ink)]"
                            @click="showPasswordConfirm = !showPasswordConfirm"
                        >
                            {{ showPasswordConfirm ? 'Tutup' : 'Lihat' }}
                        </button>
                    </div>
                    <InputError class="mt-1" :message="form.errors.password_confirmation" />
                </div>
            </div>

            <InputError :message="form.errors.website" />

            <TurnstileWidget v-model="form.cf_turnstile_token" :error="form.errors.cf_turnstile_token" />

            <button
                type="submit"
                :disabled="form.processing"
                class="btn-primary mt-2 h-11 w-full justify-center text-[14px]"
            >
                {{ form.processing ? 'Mengirim kode ke email...' : 'Kirim Kode Verifikasi' }}
            </button>

            <p class="text-center text-[12px] text-[var(--ink-2)]">
                Kode OTP 6 digit akan dikirim ke email Anda untuk memastikan akun asli dan mencegah spam.
            </p>
        </form>

        <!-- STEP 2: 6-Digit Email OTP Verification -->
        <form v-else class="space-y-4" @submit.prevent="verifyOtp">
            <div class="hidden" aria-hidden="true">
                <label for="otp_website">Website</label>
                <input id="otp_website" v-model="otpForm.website" type="text" tabindex="-1" autocomplete="off" />
            </div>

            <div class="rounded-[var(--radius-control)] border border-[var(--border)] bg-[var(--surface-2)] px-3.5 py-2.5 text-xs text-[var(--ink-2)]">
                <div class="flex items-center justify-between gap-2">
                    <span>Toko: <strong class="text-[var(--ink)]">{{ otpSession.store_name }}</strong></span>
                    <span v-if="expiresMinutesLeft > 0">Berlaku {{ expiresMinutesLeft }} menit</span>
                </div>
            </div>

            <div
                v-if="mailIsLog"
                class="rounded-[var(--radius-control)] border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-800"
            >
                Mode lokal (<code>MAIL_MAILER=log</code>): kode OTP tercatat di <code>storage/logs/laravel.log</code>. Atur Gmail SMTP di <code>.env</code> agar kode terkirim ke inbox Gmail.
            </div>

            <div>
                <label for="otp_code" class="field-label">Kode verifikasi (6 digit)</label>
                <input
                    id="otp_code"
                    :value="otpForm.otp_code"
                    type="text"
                    inputmode="numeric"
                    maxlength="6"
                    required
                    autofocus
                    autocomplete="one-time-code"
                    class="field-input block min-h-[52px] w-full py-3 text-center font-mono text-xl font-semibold tracking-[0.32em] sm:text-2xl sm:tracking-[0.45em]"
                    placeholder="000000"
                    @input="handleOtpInput"
                />
                <InputError
                    class="mt-1.5"
                    :message="otpForm.errors.otp_code || page.props.errors?.otp_code || otpForm.errors.email || page.props.errors?.email || otpForm.errors.website"
                />
            </div>

            <button
                type="submit"
                :disabled="otpForm.processing || otpForm.otp_code.length !== 6"
                class="btn-primary h-11 w-full justify-center text-[14px]"
            >
                {{ otpForm.processing ? 'Memverifikasi...' : 'Verifikasi & Buat Toko' }}
            </button>

            <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-xs">
                <button
                    type="button"
                    class="font-medium text-[var(--ink-2)] hover:text-[var(--ink)] hover:underline"
                    @click="editRegistrationData"
                >
                    Ubah data pendaftaran
                </button>

                <button
                    type="button"
                    :disabled="cooldownSeconds > 0 || resending"
                    class="font-medium text-[var(--accent)] hover:underline disabled:cursor-not-allowed disabled:opacity-50"
                    @click="resendOtp"
                >
                    <template v-if="resending">Mengirim ulang...</template>
                    <template v-else-if="cooldownSeconds > 0">Kirim ulang ({{ cooldownSeconds }}d)</template>
                    <template v-else>Kirim ulang kode</template>
                </button>
            </div>
        </form>

        <div class="mt-6 border-t border-[var(--border)] pt-4 text-center text-[13px] text-[var(--ink-2)]">
            Sudah punya akun?
            <Link :href="route('login')" class="font-medium text-[var(--accent)] hover:underline">
                Masuk
            </Link>
        </div>
    </GuestLayout>
</template>
