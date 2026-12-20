<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import InputError from '@/Components/InputError.vue';

const props = defineProps({
    form: { type: Object, required: true },
    categories: { type: Array, default: () => [] },
    suppliers: { type: Array, default: () => [] },
    mode: { type: String, default: 'create' },
    currentStock: { type: Number, default: 0 },
    currentPhotoUrl: { type: String, default: null },
    submitLabel: { type: String, default: 'Simpan' },
});

defineEmits(['submit']);

const preview = ref(props.currentPhotoUrl);
const photoMode = ref('upload');
const urlPreviewError = ref(false);
const isManualCode = ref(props.mode === 'edit' && Boolean(props.form.code));
const isGenerating = ref(false);
let codeTimer = null;

async function fetchGeneratedCode(name) {
    const trimmed = (name || '').trim();
    if (!trimmed) return;

    isGenerating.value = true;
    try {
        const url = route('products.generate-code') + '?name=' + encodeURIComponent(trimmed);
        const res = await fetch(url, { headers: { Accept: 'application/json' } });
        if (res.ok) {
            const data = await res.json();
            if (data.code && !isManualCode.value) {
                props.form.code = data.code;
            }
        }
    } catch {
        // silent fail
    } finally {
        isGenerating.value = false;
    }
}

watch(
    () => props.form.name,
    (newName) => {
        if (props.mode === 'create' && !isManualCode.value) {
            clearTimeout(codeTimer);
            codeTimer = setTimeout(() => {
                fetchGeneratedCode(newName);
            }, 300);
        }
    }
);

onBeforeUnmount(() => {
    clearTimeout(codeTimer);
});

function onManualCodeEdit() {
    isManualCode.value = true;
}

function resetToAutoCode() {
    isManualCode.value = false;
    fetchGeneratedCode(props.form.name);
}

function switchPhotoMode(mode) {
    photoMode.value = mode;
    urlPreviewError.value = false;

    if (mode === 'upload') {
        props.form.photo_url = '';
        preview.value = props.form.photo ? URL.createObjectURL(props.form.photo) : props.currentPhotoUrl;
    } else {
        props.form.photo = null;
        preview.value = props.form.photo_url?.trim() || props.currentPhotoUrl;
    }
}

function onPhoto(e) {
    const file = e.target.files[0] ?? null;
    props.form.photo = file;
    props.form.photo_url = '';
    urlPreviewError.value = false;
    if (file) {
        preview.value = URL.createObjectURL(file);
        props.form.remove_photo = false;
    }
}

function onPhotoUrlInput() {
    const val = (props.form.photo_url || '').trim();
    urlPreviewError.value = false;
    props.form.photo = null;
    if (val) {
        props.form.remove_photo = false;
        preview.value = val;
    } else {
        preview.value = props.currentPhotoUrl;
    }
}

const input = 'field-input block w-full';
const label = 'field-label';
</script>

<template>
    <form class="space-y-4" @submit.prevent="$emit('submit')">
        <!-- Informasi Utama Barang -->
        <div class="surface-card grid gap-4 p-4 md:grid-cols-2">
            <div class="border-b border-[var(--border)] pb-3 md:col-span-2">
                <h2 class="text-[15px] font-semibold text-[var(--ink)]">Informasi barang</h2>
            </div>

            <!-- Nama Barang (Diutamakan agar kode langsung terbuat) -->
            <div>
                <label for="name" :class="label">Nama barang</label>
                <input
                    id="name"
                    v-model="form.name"
                    type="text"
                    placeholder="Contoh: Beras Bulog 5 kg"
                    :class="input"
                    required
                    autofocus
                />
                <InputError class="mt-1" :message="form.errors.name" />
            </div>

            <!-- Kode Barang Otomatis -->
            <div>
                <div class="flex items-center justify-between">
                    <label for="code" :class="label">Kode barang</label>
                    <div class="flex items-center gap-2">
                        <span
                            v-if="!isManualCode && form.code"
                            class="inline-flex items-center gap-1 rounded-[4px] bg-[var(--accent-soft)] px-2 py-0.5 text-[11px] font-medium text-[var(--accent)]"
                        >
                            {{ isGenerating ? 'Membuat...' : 'Otomatis' }}
                        </span>
                        <button
                            v-if="isManualCode"
                            type="button"
                            class="text-xs font-medium text-[var(--accent)] hover:underline"
                            title="Kembalikan kode otomatis berdasarkan nama"
                            @click="resetToAutoCode"
                        >
                            Buat Otomatis
                        </button>
                    </div>
                </div>
                <input
                    id="code"
                    v-model="form.code"
                    type="text"
                    placeholder="Contoh: BRS-001"
                    :class="[input, 'font-mono font-semibold uppercase tracking-wider text-blue-900']"
                    required
                    @input="onManualCodeEdit"
                />
                <p class="mt-1 text-xs text-slate-400">
                    Otomatis dibuat dari nama barang (dapat diubah manual jika ada kode/barcode sendiri).
                </p>
                <InputError class="mt-1" :message="form.errors.code" />
            </div>

            <div>
                <label for="category_id" :class="label">Kategori</label>
                <select id="category_id" v-model="form.category_id" :class="input">
                    <option value="">— Tanpa kategori —</option>
                    <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
                <InputError class="mt-1" :message="form.errors.category_id" />
            </div>

            <div>
                <label for="supplier_id" :class="label">Pemasok</label>
                <select id="supplier_id" v-model="form.supplier_id" :class="input">
                    <option value="">— Tanpa pemasok —</option>
                    <option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option>
                </select>
                <InputError class="mt-1" :message="form.errors.supplier_id" />
            </div>

            <div>
                <label for="purchase_price" :class="label">Harga beli (per satuan terkecil)</label>
                <input id="purchase_price" v-model="form.purchase_price" type="number" min="0" step="1" placeholder="0" :class="input" required />
                <InputError class="mt-1" :message="form.errors.purchase_price" />
            </div>

            <div>
                <label for="selling_price" :class="label">Harga jual (per satuan terkecil)</label>
                <input id="selling_price" v-model="form.selling_price" type="number" min="0" step="1" placeholder="0" :class="input" required />
                <InputError class="mt-1" :message="form.errors.selling_price" />
            </div>
        </div>

        <!-- Satuan dan Stok -->
        <div class="grid gap-6 rounded-2xl border border-slate-100 bg-white p-6 shadow-xs md:grid-cols-2">
            <div class="md:col-span-2 border-b border-slate-100 pb-3">
                <h3 class="font-bold text-slate-900">Satuan dan Stok Barang</h3>
                <p class="text-xs text-slate-500">
                    Stok selalu dihitung dalam satuan terkecil. Jika barang dibeli per kemasan dus/karung, isi satuan kemasan agar otomatis dikonversi.
                </p>
            </div>

            <div>
                <label for="unit" :class="label">Satuan terkecil</label>
                <input id="unit" v-model="form.unit" type="text" placeholder="pcs, kg, butir, bungkus" :class="input" required />
                <InputError class="mt-1" :message="form.errors.unit" />
            </div>

            <div>
                <label for="min_stock" :class="label">Batas stok minimum</label>
                <input id="min_stock" v-model="form.min_stock" type="number" min="0" placeholder="10" :class="input" required />
                <p class="mt-1 text-xs text-slate-400">Sistem akan memberi peringatan jika stok berada di bawah angka ini.</p>
                <InputError class="mt-1" :message="form.errors.min_stock" />
            </div>

            <div>
                <label for="pack_unit" :class="label">Satuan kemasan (opsional)</label>
                <input id="pack_unit" v-model="form.pack_unit" type="text" placeholder="dus, karung, tray, renceng" :class="input" />
                <InputError class="mt-1" :message="form.errors.pack_unit" />
            </div>

            <div>
                <label for="units_per_pack" :class="label">Isi per kemasan</label>
                <input id="units_per_pack" v-model="form.units_per_pack" type="number" min="1" :class="input" required />
                <p v-if="form.pack_unit" class="mt-1 text-xs text-slate-500 font-medium">
                    1 {{ form.pack_unit }} = {{ form.units_per_pack || 0 }} {{ form.unit || 'satuan' }}
                </p>
                <InputError class="mt-1" :message="form.errors.units_per_pack" />
            </div>

            <div v-if="mode === 'create'">
                <label for="initial_stock" :class="label">Stok awal</label>
                <input id="initial_stock" v-model="form.initial_stock" type="number" min="0" placeholder="0" :class="input" required />
                <p class="mt-1 text-xs text-slate-400">Jumlah stok yang langsung tersedia di toko saat ini.</p>
                <InputError class="mt-1" :message="form.errors.initial_stock" />
            </div>
            <div v-else>
                <span :class="label">Stok saat ini</span>
                <p class="mt-1.5 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm font-semibold text-slate-800">
                    {{ currentStock }} {{ form.unit }}
                </p>
                <p class="mt-1 text-xs text-slate-400">Perubahan stok dilakukan lewat menu Barang Masuk atau Barang Keluar.</p>
            </div>
        </div>

        <!-- Foto Barang (Upload File atau URL Gambar) -->
        <div class="surface-card p-5">
            <div class="flex flex-col gap-3 border-b border-[var(--border)] pb-3.5 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 class="text-[15px] font-semibold text-[var(--ink)]">Foto Barang</h3>
                    <p class="text-xs text-[var(--ink-2)]">
                        Opsional. Pilih unggah file dari perangkat atau tempel langsung URL gambar agar lebih praktis.
                    </p>
                </div>
                <div class="inline-flex rounded-[var(--radius-control)] border border-[var(--border)] bg-[var(--surface-2)] p-0.5 text-xs font-medium">
                    <button
                        type="button"
                        class="rounded-[5px] px-3 py-1.5 transition-colors"
                        :class="photoMode === 'upload' ? 'bg-[var(--surface)] text-[var(--ink)] shadow-2xs' : 'text-[var(--ink-2)] hover:text-[var(--ink)]'"
                        @click="switchPhotoMode('upload')"
                    >
                        Upload File
                    </button>
                    <button
                        type="button"
                        class="rounded-[5px] px-3 py-1.5 transition-colors"
                        :class="photoMode === 'url' ? 'bg-[var(--surface)] text-[var(--ink)] shadow-2xs' : 'text-[var(--ink-2)] hover:text-[var(--ink)]'"
                        @click="switchPhotoMode('url')"
                    >
                        Tempel URL Gambar
                    </button>
                </div>
            </div>

            <div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-start">
                <div class="shrink-0">
                    <img
                        v-if="preview && !form.remove_photo && !urlPreviewError"
                        :src="preview"
                        alt="Pratinjau foto"
                        class="h-20 w-20 rounded-xl border border-[var(--border)] bg-[var(--surface-2)] object-cover"
                        @error="urlPreviewError = true"
                    />
                    <div
                        v-else
                        class="flex h-20 w-20 items-center justify-center rounded-xl border border-dashed border-[var(--border-strong)] bg-[var(--surface-2)] px-2 text-center text-[11px] text-[var(--ink-3)]"
                    >
                        {{ urlPreviewError ? 'URL gagal dimuat' : 'Tanpa foto' }}
                    </div>
                </div>

                <div class="min-w-0 flex-1 space-y-2">
                    <template v-if="photoMode === 'upload'">
                        <input
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            class="block w-full text-sm text-[var(--ink-2)] file:mr-3 file:rounded-[var(--radius-control)] file:border-0 file:bg-[var(--accent-soft)] file:px-3 file:py-2 file:text-xs file:font-semibold file:text-[var(--accent)] hover:file:opacity-90"
                            @change="onPhoto"
                        />
                        <p class="text-xs text-[var(--ink-3)]">Format: JPG, PNG, atau WEBP. Maksimal 2 MB.</p>
                    </template>

                    <template v-else>
                        <input
                            v-model="form.photo_url"
                            type="url"
                            placeholder="https://contoh.com/gambar-produk.jpg"
                            :class="input"
                            @input="onPhotoUrlInput"
                        />
                        <p class="text-xs text-[var(--ink-3)]">
                            Tempel link gambar langsung (<code>https://...</code>). Tersimpan di database toko Anda dan tidak hilang saat server diperbarui.
                        </p>
                    </template>

                    <label
                        v-if="mode === 'edit' && currentPhotoUrl && !form.photo && !form.photo_url"
                        class="flex cursor-pointer items-center gap-2 pt-1 text-sm text-[var(--ink-2)]"
                    >
                        <input v-model="form.remove_photo" type="checkbox" class="rounded border-[var(--border-strong)] text-[var(--accent)] focus:ring-[var(--accent)]" />
                        <span>Hapus foto saat ini</span>
                    </label>

                    <InputError class="mt-1" :message="form.errors.photo || form.errors.photo_url" />
                </div>
            </div>
        </div>

        <!-- Tombol Aksi -->
        <div class="flex items-center justify-end gap-3 pt-2">
            <Link :href="route('products.index')" class="btn-secondary">
                Batal
            </Link>
            <button
                type="submit"
                :disabled="form.processing"
                class="btn-primary"
            >
                {{ form.processing ? 'Menyimpan...' : submitLabel }}
            </button>
        </div>
    </form>
</template>
