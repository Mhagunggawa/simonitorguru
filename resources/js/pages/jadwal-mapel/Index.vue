<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    Plus,
    FileSpreadsheet,
    Download,
    Upload,
    CheckCircle2,
    AlertTriangle,
    AlertCircle,
    Info,
    RefreshCw,
    X,
    UserX,
    Sparkles,
} from '@lucide/vue';
import { ref } from 'vue';
import axios from 'axios';

const props = defineProps<{
    jadwalMapels: Array<{
        id: number;
        hari: string;
        kelas_id: number;
        mata_pelajaran: { nama_mapel: string };
        guru: { name: string };
        jam_pelajarans: Array<{ id: number, urutan_jam: number, waktu_mulai: string, waktu_selesai: string }>;
    }>;
    kelas: Array<{ id: number; nama_kelas: string }>;
    jamPelajarans: Array<{ id: number; urutan_jam: number; waktu_mulai: string; waktu_selesai: string }>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Jadwal Mapel',
                href: '/jadwal-mapel',
            },
        ],
    },
});

const selectedKelas = ref<number | null>(null);

const hariList = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'];

const getJadwal = (jamId: number, hari: string) => {
    if (!selectedKelas.value) return null;
    
    // Find jadwal that matches kelas, hari, and contains the jamId
    return props.jadwalMapels.find(j => 
        j.kelas_id === selectedKelas.value && 
        j.hari === hari &&
        j.jam_pelajarans.some(jam => jam.id === jamId)
    );
};

// Modal Import State
const isImportModalOpen = ref(false);
const importFile = ref<File | null>(null);
const isValidating = ref(false);
const validationError = ref<string | null>(null);
const validationResult = ref<{
    total_rows: number;
    valid_rows: number;
    invalid_rows: number;
    is_all_valid: boolean;
    affected_classes: string[];
    detected_teachers_count: number;
    detected_subjects_count: number;
    missing_gurus: Array<{ name: string; rows: number[] }>;
    missing_kelass: Array<{ name: string; rows: number[] }>;
    missing_mapels: Array<{ name: string; rows: number[] }>;
    invalid_jams: Array<{ jam: string; rows: number[] }>;
    invalid_haris: Array<{ hari: string; rows: number[] }>;
    sample_errors: string[];
    all_errors_count: number;
} | null>(null);
const skipInvalidRows = ref(true);
const showErrorDetails = ref(false);

const formImport = useForm({
    file: null as File | null,
    mode: 'replace',
    skip_invalid: true,
});

const resetImportModal = () => {
    importFile.value = null;
    formImport.reset();
    formImport.clearErrors();
    formImport.mode = 'replace';
    formImport.skip_invalid = true;
    isValidating.value = false;
    validationError.value = null;
    validationResult.value = null;
    skipInvalidRows.value = true;
    showErrorDetails.value = false;
};

const openImportModal = () => {
    resetImportModal();
    isImportModalOpen.value = true;
};

const clearSelectedFile = () => {
    importFile.value = null;
    formImport.file = null;
    formImport.clearErrors('file');
    validationResult.value = null;
    validationError.value = null;
    isValidating.value = false;
};

const runValidation = async () => {
    if (!importFile.value) return;

    isValidating.value = true;
    validationError.value = null;
    validationResult.value = null;

    const formData = new FormData();
    formData.append('file', importFile.value);
    formData.append('mode', formImport.mode);

    try {
        const response = await axios.post('/jadwal-mapel/validate', formData, {
            headers: {
                'Content-Type': 'multipart/form-data',
            },
        });

        if (response.data && response.data.success) {
            validationResult.value = response.data.validation;
        } else {
            validationError.value = response.data?.message || 'Gagal memvalidasi data file.';
        }
    } catch (err: any) {
        validationError.value =
            err.response?.data?.message ||
            'Terjadi kesalahan saat memeriksa file Excel. Pastikan format kolom sesuai template resmi.';
    } finally {
        isValidating.value = false;
    }
};

const handleFileChange = (e: Event) => {
    const target = e.target as HTMLInputElement;
    if (target.files && target.files.length > 0) {
        importFile.value = target.files[0];
        formImport.file = target.files[0];
        formImport.clearErrors('file');
        runValidation();
    }
};

const submitImport = () => {
    if (!formImport.file) {
        formImport.setError('file', 'Silakan pilih file Excel terlebih dahulu.');
        return;
    }

    formImport.skip_invalid = skipInvalidRows.value;

    formImport.post('/jadwal-mapel/import', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            isImportModalOpen.value = false;
            resetImportModal();
        },
    });
};
</script>

<template>
    <Head title="Jadwal Mata Pelajaran" />

    <div class="flex h-full flex-1 flex-col gap-6 overflow-x-auto rounded-xl p-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-800 dark:text-slate-100">
                    Jadwal Mata Pelajaran
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Kelola dan pantau matriks jadwal pelajaran per kelas dan hari
                </p>
            </div>

            <div class="flex items-center gap-2.5 flex-wrap">
                <!-- Tombol Export Excel -->
                <a
                    :href="selectedKelas ? ('/jadwal-mapel/export?kelas_id=' + selectedKelas) : '/jadwal-mapel/export'"
                    target="_blank"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 text-sm font-semibold shadow-xs transition-colors"
                    :title="selectedKelas ? 'Export jadwal kelas yang dipilih ke Excel' : 'Export semua jadwal kelas ke Excel'"
                >
                    <Download class="w-4 h-4 text-emerald-600" />
                    <span>{{ selectedKelas ? 'Export Kelas' : 'Export Excel' }}</span>
                </a>

                <!-- Tombol Import Excel -->
                <Button
                    type="button"
                    variant="outline"
                    @click="openImportModal"
                    class="h-10 rounded-xl border-slate-200 dark:border-slate-800 hover:bg-emerald-50 dark:hover:bg-emerald-950/20 text-emerald-700 dark:text-emerald-400 font-semibold shadow-xs"
                >
                    <FileSpreadsheet class="mr-2 h-4 w-4 text-emerald-600" />
                    Import Excel
                </Button>

                <!-- Tombol Kelola Jadwal (Form) -->
                <Button as-child class="h-10 rounded-xl bg-[#79AE6F] hover:bg-[#629458] text-white font-semibold shadow-xs">
                    <Link href="/jadwal-mapel/create">
                        <Plus class="mr-2 h-4 w-4" /> Kelola Jadwal
                    </Link>
                </Button>
            </div>
        </div>

        <div class="bg-white dark:bg-slate-900 shadow-sm sm:rounded-xl border border-gray-100 dark:border-slate-800 p-4">
            <div class="max-w-xs">
                <label for="kelas" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Pilih Kelas</label>
                <select 
                    id="kelas" 
                    v-model="selectedKelas"
                    class="flex h-10 w-full items-center justify-between rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted-foreground focus:outline-none focus:ring-2 focus:ring-ring focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <option :value="null">-- Pilih Kelas --</option>
                    <option v-for="k in kelas" :key="k.id" :value="k.id">
                        {{ k.nama_kelas }}
                    </option>
                </select>
            </div>
        </div>

        <!-- Empty State -->
        <div v-if="!selectedKelas" class="flex flex-col items-center justify-center p-12 bg-white dark:bg-slate-900 shadow-sm sm:rounded-xl border border-gray-100 dark:border-slate-800 text-center">
            <svg class="w-16 h-16 text-gray-300 dark:text-slate-700 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 002-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
            <h3 class="text-lg font-medium text-gray-900 dark:text-gray-100">Silakan pilih kelas</h3>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Pilih kelas pada dropdown di atas untuk melihat jadwal pelajarannya.</p>
        </div>

        <!-- Matriks Table -->
        <div v-else class="bg-white dark:bg-slate-900 shadow-sm sm:rounded-xl border border-gray-100 dark:border-slate-800 overflow-x-auto">
            <table class="w-full text-sm text-left border-collapse">
                <thead class="text-xs uppercase bg-gray-50 dark:bg-slate-800/50 text-gray-500 dark:text-gray-400 border-b border-gray-100 dark:border-slate-800">
                    <tr>
                        <th class="px-4 py-3 font-semibold border-r border-gray-100 dark:border-slate-800 w-[120px] text-center bg-gray-100 dark:bg-slate-800">
                            Jam \ Hari
                        </th>
                        <th v-for="hari in hariList" :key="hari" class="px-4 py-3 font-semibold text-center border-r border-gray-100 dark:border-slate-800 last:border-0 min-w-[150px]">
                            {{ hari }}
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-slate-800">
                    <tr v-for="jam in jamPelajarans" :key="jam.id" class="hover:bg-blue-50/30 dark:hover:bg-slate-800/30 transition-colors">
                        <td class="px-4 py-3 border-r border-gray-100 dark:border-slate-800 text-center bg-gray-50/50 dark:bg-slate-800/20">
                            <div class="font-semibold text-gray-700 dark:text-gray-300">Jam {{ jam.urutan_jam }}</div>
                            <div class="text-[10px] text-gray-500">{{ jam.waktu_mulai.substring(0,5) }} - {{ jam.waktu_selesai.substring(0,5) }}</div>
                        </td>
                        <td v-for="hari in hariList" :key="hari" class="px-4 py-3 border-r border-gray-100 dark:border-slate-800 last:border-0 text-center align-middle">
                            <template v-if="getJadwal(jam.id, hari)">
                                <div class="flex flex-col items-center justify-center p-2 rounded-lg bg-indigo-50/50 dark:bg-indigo-900/20 border border-indigo-100 dark:border-indigo-800/30">
                                    <span class="font-bold text-indigo-700 dark:text-indigo-400 text-xs mb-1">
                                        {{ getJadwal(jam.id, hari)?.mata_pelajaran?.nama_mapel }}
                                    </span>
                                    <span class="text-[11px] text-gray-600 dark:text-gray-400">
                                        {{ getJadwal(jam.id, hari)?.guru?.name }}
                                    </span>
                                </div>
                            </template>
                            <template v-else>
                                <span class="text-gray-300 dark:text-slate-600 text-xs">-</span>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Modal Import Excel -->
        <Dialog :open="isImportModalOpen" @update:open="isImportModalOpen = $event">
            <DialogContent class="sm:max-w-2xl max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle class="flex items-center gap-2 text-lg font-bold text-slate-800 dark:text-slate-100">
                        <FileSpreadsheet class="w-5 h-5 text-[#79AE6F]" />
                        Import Jadwal Pelajaran dari Excel
                    </DialogTitle>
                    <DialogDescription class="text-sm text-slate-500 dark:text-slate-400">
                        Sistem akan memeriksa nama guru, kelas, mata pelajaran, dan jam pelajaran secara otomatis sebelum data dimasukkan untuk mencegah benturan dan crash sistem.
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-4 py-2">
                    <!-- Template Download Card -->
                    <div class="p-4 rounded-2xl bg-[#79AE6F]/10 border border-[#79AE6F]/20 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                        <div class="space-y-1">
                            <h4 class="text-sm font-semibold text-slate-800 dark:text-slate-100 flex items-center gap-1.5">
                                <Download class="size-4 text-[#79AE6F]" />
                                Unduh Template Resmi
                            </h4>
                            <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                                Dilengkapi sheet referensi <b>Daftar Kelas</b>, <b>Mapel</b>, <b>Guru</b>, dan <b>Jam</b> agar data cocok dengan database.
                            </p>
                        </div>
                        <a
                            href="/jadwal-mapel/template"
                            target="_blank"
                            class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-[#79AE6F] hover:bg-[#629458] text-white text-xs font-semibold whitespace-nowrap transition-all shadow-sm shrink-0"
                        >
                            <Download class="w-3.5 h-3.5" />
                            Unduh Template
                        </a>
                    </div>

                    <!-- Mode Import Selection -->
                    <div class="space-y-2">
                        <Label class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                            Pilih Mode Import
                        </Label>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                            <label
                                :class="[
                                    'flex flex-col p-3 rounded-xl border cursor-pointer transition-all text-xs',
                                    formImport.mode === 'replace'
                                        ? 'border-[#79AE6F] bg-[#79AE6F]/10 dark:bg-[#79AE6F]/20 ring-1 ring-[#79AE6F]'
                                        : 'border-slate-200 dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-900/50'
                                ]"
                            >
                                <input type="radio" v-model="formImport.mode" value="replace" @change="runValidation" class="sr-only" />
                                <span class="font-bold text-slate-800 dark:text-slate-100 flex items-center justify-between">
                                    Timpa Terkait
                                    <span v-if="formImport.mode === 'replace'" class="size-2 rounded-full bg-[#79AE6F]"></span>
                                </span>
                                <span class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                                    Memperbarui jadwal kelas & hari yang ada di Excel saja. (Rekomendasi)
                                </span>
                            </label>

                            <label
                                :class="[
                                    'flex flex-col p-3 rounded-xl border cursor-pointer transition-all text-xs',
                                    formImport.mode === 'append'
                                        ? 'border-[#79AE6F] bg-[#79AE6F]/10 dark:bg-[#79AE6F]/20 ring-1 ring-[#79AE6F]'
                                        : 'border-slate-200 dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-900/50'
                                ]"
                            >
                                <input type="radio" v-model="formImport.mode" value="append" @change="runValidation" class="sr-only" />
                                <span class="font-bold text-slate-800 dark:text-slate-100 flex items-center justify-between">
                                    Tambah (Append)
                                    <span v-if="formImport.mode === 'append'" class="size-2 rounded-full bg-[#79AE6F]"></span>
                                </span>
                                <span class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                                    Menambahkan jadwal baru tanpa menghapus jadwal sebelumnya.
                                </span>
                            </label>

                            <label
                                :class="[
                                    'flex flex-col p-3 rounded-xl border cursor-pointer transition-all text-xs',
                                    formImport.mode === 'reset'
                                        ? 'border-red-500 bg-red-50 dark:bg-red-950/20 ring-1 ring-red-500'
                                        : 'border-slate-200 dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-900/50'
                                ]"
                            >
                                <input type="radio" v-model="formImport.mode" value="reset" @change="runValidation" class="sr-only" />
                                <span class="font-bold text-red-700 dark:text-red-400 flex items-center justify-between">
                                    Reset Total
                                    <span v-if="formImport.mode === 'reset'" class="size-2 rounded-full bg-red-500"></span>
                                </span>
                                <span class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                                    Kosongkan seluruh jadwal mapel sekolah sebelum mengisi data baru.
                                </span>
                            </label>
                        </div>
                    </div>

                    <!-- File Input Area -->
                    <div class="space-y-2">
                        <Label for="file-upload-jadwal" class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                            Pilih File Excel (.xlsx / .xls / .csv)
                        </Label>

                        <div v-if="!importFile" class="border-2 border-dashed border-slate-200 dark:border-slate-800 rounded-2xl p-6 text-center hover:bg-slate-50 dark:hover:bg-slate-900/50 transition-colors">
                            <Upload class="w-8 h-8 text-[#79AE6F] mx-auto mb-2 opacity-80" />
                            <input 
                                id="file-upload-jadwal"
                                type="file" 
                                accept=".xlsx,.xls,.csv"
                                @change="handleFileChange"
                                class="hidden" 
                            />
                            <label for="file-upload-jadwal" class="cursor-pointer">
                                <span class="font-semibold text-[#79AE6F] hover:underline text-sm">
                                    Klik untuk memilih file dari komputer
                                </span>
                                <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">
                                    Format didukung: .xlsx, .xls, .csv (Maksimal 10MB)
                                </p>
                            </label>
                        </div>

                        <!-- File Already Selected Bar -->
                        <div v-else class="flex items-center justify-between p-3.5 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/60">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="size-9 rounded-xl bg-emerald-100 dark:bg-emerald-950/60 text-[#79AE6F] flex items-center justify-center shrink-0">
                                    <FileSpreadsheet class="size-5" />
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold text-slate-800 dark:text-slate-100 truncate">
                                        {{ importFile.name }}
                                    </p>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                        {{ (importFile.size / 1024).toFixed(1) }} KB
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <Button 
                                    type="button" 
                                    variant="ghost" 
                                    size="sm" 
                                    @click="runValidation"
                                    :disabled="isValidating"
                                    class="h-8 px-2.5 text-xs text-slate-600 dark:text-slate-300"
                                    title="Periksa ulang file ini"
                                >
                                    <RefreshCw :class="['w-3.5 h-3.5 mr-1', isValidating && 'animate-spin']" />
                                    Cek Ulang
                                </Button>
                                <Button 
                                    type="button" 
                                    variant="ghost" 
                                    size="sm" 
                                    @click="clearSelectedFile"
                                    class="h-8 w-8 p-0 text-red-500 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30 rounded-lg"
                                    title="Hapus file terpilih"
                                >
                                    <X class="w-4 h-4" />
                                </Button>
                            </div>
                        </div>

                        <p v-if="formImport.errors.file" class="text-xs text-red-500 font-medium">
                            {{ formImport.errors.file }}
                        </p>
                    </div>

                    <!-- PRE-CHECK & VALIDATION FEEDBACK SECTION -->
                    <!-- 1. Sedang Memeriksa File -->
                    <div v-if="isValidating" class="p-4 rounded-2xl border border-blue-200 dark:border-blue-900 bg-blue-50/70 dark:bg-blue-950/30 flex items-center gap-3">
                        <Spinner class="w-5 h-5 text-blue-600 shrink-0" />
                        <div class="space-y-0.5">
                            <h5 class="text-xs font-bold text-blue-900 dark:text-blue-200">
                                Memeriksa Integritas Data & Guru...
                            </h5>
                            <p class="text-[11px] text-blue-700 dark:text-blue-300">
                                Mengecek apakah seluruh nama guru, kelas, mapel, dan jam cocok dengan sistem untuk mencegah error/crash database.
                            </p>
                        </div>
                    </div>

                    <!-- 2. Error Validasi File -->
                    <div v-else-if="validationError" class="p-4 rounded-2xl border border-red-200 dark:border-red-900 bg-red-50/70 dark:bg-red-950/30 flex items-start gap-3">
                        <AlertCircle class="w-5 h-5 text-red-600 shrink-0 mt-0.5" />
                        <div class="space-y-1 flex-1">
                            <h5 class="text-xs font-bold text-red-900 dark:text-red-200">
                                Gagal Memeriksa File Excel
                            </h5>
                            <p class="text-[11px] text-red-700 dark:text-red-300">
                                {{ validationError }}
                            </p>
                            <Button type="button" variant="outline" size="sm" @click="runValidation" class="mt-2 text-xs h-7 rounded-lg">
                                <RefreshCw class="w-3 h-3 mr-1" /> Coba Periksa Ulang
                            </Button>
                        </div>
                    </div>

                    <!-- 3. Hasil Validasi: 100% Cocok (Semua Valid) -->
                    <div v-else-if="validationResult && validationResult.is_all_valid" class="p-4 rounded-2xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50/80 dark:bg-emerald-950/30 space-y-3">
                        <div class="flex items-start gap-2.5">
                            <CheckCircle2 class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5" />
                            <div>
                                <h5 class="text-xs font-bold text-emerald-900 dark:text-emerald-200">
                                    Pemeriksaan Berhasil: Semua Data Valid & Cocok!
                                </h5>
                                <p class="text-[11px] text-emerald-700 dark:text-emerald-300 mt-0.5">
                                    Seluruh nama guru, kelas, mata pelajaran, dan urutan jam terverifikasi di database. Data aman untuk langsung diimpor tanpa risiko crash.
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-1 border-t border-emerald-200/60 dark:border-emerald-800/40 text-[11px]">
                            <div class="p-2.5 rounded-xl bg-white dark:bg-slate-900 border border-emerald-100 dark:border-emerald-900/50">
                                <span class="text-slate-500 block">Total Baris:</span>
                                <b class="text-slate-800 dark:text-slate-100 text-sm">{{ validationResult.valid_rows }}</b>
                            </div>
                            <div class="p-2.5 rounded-xl bg-white dark:bg-slate-900 border border-emerald-100 dark:border-emerald-900/50">
                                <span class="text-slate-500 block">Guru Terdeteksi:</span>
                                <b class="text-slate-800 dark:text-slate-100 text-sm">{{ validationResult.detected_teachers_count }}</b>
                            </div>
                            <div class="p-2.5 rounded-xl bg-white dark:bg-slate-900 border border-emerald-100 dark:border-emerald-900/50">
                                <span class="text-slate-500 block">Mata Pelajaran:</span>
                                <b class="text-slate-800 dark:text-slate-100 text-sm">{{ validationResult.detected_subjects_count }}</b>
                            </div>
                            <div class="p-2.5 rounded-xl bg-white dark:bg-slate-900 border border-emerald-100 dark:border-emerald-900/50">
                                <span class="text-slate-500 block">Kelas Terdampak:</span>
                                <b class="text-slate-800 dark:text-slate-100 text-sm">{{ validationResult.affected_classes.length }}</b>
                            </div>
                        </div>

                        <div v-if="validationResult.affected_classes.length > 0" class="text-[11px] text-slate-600 dark:text-slate-400">
                            Kelas: <span class="font-semibold text-slate-800 dark:text-slate-200">{{ validationResult.affected_classes.join(', ') }}</span>
                        </div>
                    </div>

                    <!-- 4. Hasil Validasi: Ditemukan Data yang Tidak Terdaftar (Peringatan & Rincian) -->
                    <div v-else-if="validationResult && !validationResult.is_all_valid" class="p-4 rounded-2xl border border-amber-300 dark:border-amber-800 bg-amber-50/80 dark:bg-amber-950/30 space-y-3.5">
                        <div class="flex items-start gap-2.5">
                            <AlertTriangle class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" />
                            <div class="flex-1">
                                <h5 class="text-xs font-bold text-amber-900 dark:text-amber-200">
                                    Pemeriksaan Keamanan: Ditemukan Data Belum Terdaftar
                                </h5>
                                <p class="text-[11px] text-amber-700 dark:text-amber-300 mt-0.5 leading-relaxed">
                                    Sistem mendeteksi ada data guru atau relasi lain yang tidak ditemukan di database. Sistem memblokir baris ini agar database tidak crash saat proses penyimpanan.
                                </p>
                            </div>
                        </div>

                        <!-- Status Baris -->
                        <div class="flex items-center gap-2 text-xs">
                            <span class="px-2.5 py-1 rounded-lg bg-emerald-100 dark:bg-emerald-950 text-emerald-800 dark:text-emerald-300 font-semibold">
                                {{ validationResult.valid_rows }} Baris Siap Impor
                            </span>
                            <span class="px-2.5 py-1 rounded-lg bg-red-100 dark:bg-red-950 text-red-800 dark:text-red-300 font-semibold">
                                {{ validationResult.invalid_rows }} Baris Bermasalah
                            </span>
                        </div>

                        <!-- Rincian Guru Tidak Ditemukan -->
                        <div v-if="validationResult.missing_gurus.length > 0" class="p-3 rounded-xl bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-900 space-y-2">
                            <div class="flex items-center gap-1.5 text-xs font-bold text-red-800 dark:text-red-300">
                                <UserX class="w-4 h-4 text-red-600" />
                                <span>Nama Guru Tidak Ditemukan di Sistem ({{ validationResult.missing_gurus.length }} Nama):</span>
                            </div>
                            <p class="text-[11px] text-red-700 dark:text-red-400">
                                Nama guru di bawah ini belum ada di master pengguna atau penulisannya berbeda:
                            </p>
                            <div class="max-h-36 overflow-y-auto space-y-1.5 pr-1">
                                <div 
                                    v-for="guru in validationResult.missing_gurus" 
                                    :key="guru.name"
                                    class="flex items-center justify-between gap-2 p-2 rounded-lg bg-white dark:bg-slate-900 border border-red-100 dark:border-red-900/60 text-xs"
                                >
                                    <span class="font-bold text-red-700 dark:text-red-400 truncate">{{ guru.name }}</span>
                                    <span class="text-[10px] text-slate-500 whitespace-nowrap bg-slate-100 dark:bg-slate-800 px-1.5 py-0.5 rounded">
                                        Baris Excel: {{ guru.rows.slice(0, 5).join(', ') }}{{ guru.rows.length > 5 ? '...' : '' }}
                                    </span>
                                </div>
                            </div>
                            <p class="text-[10px] text-slate-500 dark:text-slate-400 italic">
                                * Saran: Buka sheet 'Daftar Guru' pada file template untuk melihat nama guru yang telah terdaftar di sistem.
                            </p>
                        </div>

                        <!-- Rincian Kelas Tidak Ditemukan -->
                        <div v-if="validationResult.missing_kelass.length > 0" class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-900 space-y-1.5">
                            <div class="text-xs font-bold text-amber-800 dark:text-amber-300">
                                Kelas Tidak Terdaftar ({{ validationResult.missing_kelass.length }}):
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <span 
                                    v-for="k in validationResult.missing_kelass" 
                                    :key="k.name"
                                    class="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded bg-white dark:bg-slate-900 border border-amber-200 text-amber-800 dark:text-amber-300"
                                >
                                    <b>{{ k.name }}</b> (Baris: {{ k.rows.join(', ') }})
                                </span>
                            </div>
                        </div>

                        <!-- Rincian Mapel Tidak Ditemukan -->
                        <div v-if="validationResult.missing_mapels.length > 0" class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-900 space-y-1.5">
                            <div class="text-xs font-bold text-amber-800 dark:text-amber-300">
                                Mata Pelajaran Tidak Terdaftar ({{ validationResult.missing_mapels.length }}):
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <span 
                                    v-for="m in validationResult.missing_mapels" 
                                    :key="m.name"
                                    class="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded bg-white dark:bg-slate-900 border border-amber-200 text-amber-800 dark:text-amber-300"
                                >
                                    <b>{{ m.name }}</b> (Baris: {{ m.rows.join(', ') }})
                                </span>
                            </div>
                        </div>

                        <!-- Jam & Hari Bermasalah -->
                        <div v-if="validationResult.invalid_jams.length > 0 || validationResult.invalid_haris.length > 0" class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-900 space-y-1 text-xs text-amber-800 dark:text-amber-300">
                            <div v-if="validationResult.invalid_jams.length > 0">
                                <b>Jam Pelajaran Salah:</b>
                                <span v-for="j in validationResult.invalid_jams" :key="j.jam" class="ml-1">
                                    "{{ j.jam }}" (Baris {{ j.rows.join(', ') }})
                                </span>
                            </div>
                            <div v-if="validationResult.invalid_haris.length > 0">
                                <b>Format Hari Salah:</b>
                                <span v-for="h in validationResult.invalid_haris" :key="h.hari" class="ml-1">
                                    "{{ h.hari }}" (Baris {{ h.rows.join(', ') }})
                                </span>
                            </div>
                        </div>

                        <!-- Opsi Skip Invalid Rows -->
                        <div v-if="validationResult.valid_rows > 0" class="p-3 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 space-y-1">
                            <label class="flex items-start gap-2.5 cursor-pointer">
                                <input 
                                    type="checkbox" 
                                    v-model="skipInvalidRows" 
                                    class="mt-0.5 size-4 rounded border-gray-300 text-[#79AE6F] focus:ring-[#79AE6F]" 
                                />
                                <div class="text-xs">
                                    <span class="font-bold text-slate-800 dark:text-slate-100">
                                        Abaikan baris bermasalah & tetap impor {{ validationResult.valid_rows }} baris yang valid
                                    </span>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                        Sistem hanya akan menyimpan baris data yang cocok dengan database dan melewati data guru/relasi yang belum ada secara aman tanpa error.
                                    </p>
                                </div>
                            </label>
                        </div>

                        <div v-else class="p-3 rounded-xl bg-red-100 dark:bg-red-950/50 text-red-800 dark:text-red-300 text-xs font-semibold">
                            Tidak ada baris yang valid untuk diimpor. Mohon perbaiki nama guru atau data lainnya pada file Excel sesuai template sebelum mengimpor.
                        </div>
                    </div>
                </div>

                <DialogFooter class="gap-2 sm:gap-0 sticky bottom-0 bg-white dark:bg-slate-950 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <Button 
                        type="button" 
                        variant="outline" 
                        @click="isImportModalOpen = false" 
                        :disabled="formImport.processing"
                        class="h-10 rounded-xl"
                    >
                        Batal
                    </Button>
                    <Button 
                        type="button" 
                        @click="submitImport" 
                        :disabled="formImport.processing || isValidating || !importFile || (validationResult && validationResult.valid_rows === 0) || (validationResult && !validationResult.is_all_valid && !skipInvalidRows) || validationError !== null"
                        class="h-10 rounded-xl bg-[#79AE6F] hover:bg-[#629458] text-white font-semibold px-5"
                    >
                        <Spinner v-if="formImport.processing" class="mr-2 h-4 w-4" />
                        <span v-else-if="isValidating">Memeriksa Data...</span>
                        <span v-else-if="validationResult && validationResult.is_all_valid">
                            Impor Semua ({{ validationResult.valid_rows }} Jadwal)
                        </span>
                        <span v-else-if="validationResult && !validationResult.is_all_valid && skipInvalidRows">
                            Impor ({{ validationResult.valid_rows }} Baris Valid)
                        </span>
                        <span v-else>Mulai Import</span>
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
