<script setup lang="ts">
import { Calendar, CalendarRange, Download, ImageDown, Loader2 } from '@lucide/vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const props = defineProps<{
    open: boolean;
    title: string;
    description: string;
    endpoint: string;
    availableYears: number[];
    defaultYear?: number;
    defaultMonth?: number;
    fallbackFilename?: string;
}>();

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

const now = new Date();
const mode = ref<'bulan' | 'kustom' | 'tahun'>('bulan');
const selectedYear = ref<number>(props.defaultYear || now.getFullYear());
const selectedMonth = ref<number>(props.defaultMonth || now.getMonth() + 1);
const startDate = ref<string>('');
const endDate = ref<string>('');
const isDownloading = ref<boolean>(false);

const bulanOptions = [
    { value: 1, label: 'Januari' },
    { value: 2, label: 'Februari' },
    { value: 3, label: 'Maret' },
    { value: 4, label: 'April' },
    { value: 5, label: 'Mei' },
    { value: 6, label: 'Juni' },
    { value: 7, label: 'Juli' },
    { value: 8, label: 'Agustus' },
    { value: 9, label: 'September' },
    { value: 10, label: 'Oktober' },
    { value: 11, label: 'November' },
    { value: 12, label: 'Desember' },
];

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            if (props.defaultYear) {
                selectedYear.value = props.defaultYear;
            }

            if (props.defaultMonth) {
                selectedMonth.value = props.defaultMonth;
            }
        }
    },
);

const extractFilename = (contentDisposition?: string): string => {
    if (contentDisposition) {
        const utf8Match = contentDisposition.match(/filename\*=UTF-8''([^;]+)/i);

        if (utf8Match?.[1]) {
            return decodeURIComponent(utf8Match[1]);
        }

        const standardMatch = contentDisposition.match(/filename="?([^"]+)"?/i);

        if (standardMatch?.[1]) {
            return standardMatch[1];
        }
    }

    return props.fallbackFilename || 'foto-dokumentasi.zip';
};

const handleDownload = async () => {
    if (mode.value === 'kustom') {
        if (!startDate.value || !endDate.value) {
            Swal.fire({
                title: 'Tanggal Belum Lengkap',
                text: 'Silakan pilih tanggal mulai dan tanggal sampai terlebih dahulu.',
                icon: 'warning',
            });

            return;
        }

        if (endDate.value < startDate.value) {
            Swal.fire({
                title: 'Rentang Tanggal Tidak Valid',
                text: 'Tanggal sampai harus sama atau setelah tanggal mulai.',
                icon: 'warning',
            });

            return;
        }
    }

    const params: Record<string, string | number> = {
        filter_type: mode.value,
    };

    if (mode.value === 'bulan') {
        params.filter_bulan = selectedMonth.value;
        params.filter_tahun = selectedYear.value;
    } else if (mode.value === 'tahun') {
        params.filter_tahun = selectedYear.value;
    } else {
        params.start_date = startDate.value;
        params.end_date = endDate.value;
    }

    isDownloading.value = true;

    try {
        const response = await axios.get(props.endpoint, {
            params,
            responseType: 'blob',
        });

        const blob = new Blob([response.data], { type: 'application/zip' });
        const url = window.URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = extractFilename(response.headers['content-disposition']);
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.URL.revokeObjectURL(url);

        emit('update:open', false);
    } catch (error: any) {
        let message = 'Gagal mengunduh foto dokumentasi. Silakan coba lagi.';

        if (error?.response?.data instanceof Blob) {
            try {
                const text = await error.response.data.text();
                const parsed = JSON.parse(text);

                if (parsed?.message) {
                    message = parsed.message;
                }
            } catch {
                // Keep default message
            }
        } else if (error?.response?.data?.message) {
            message = error.response.data.message;
        }

        emit('update:open', false);

        setTimeout(() => {
            Swal.fire({
                title: error?.response?.status === 404 ? 'Foto Tidak Ditemukan' : 'Gagal Mengunduh',
                text: message,
                icon: error?.response?.status === 404 ? 'info' : 'error',
            });
        }, 120);
    } finally {
        isDownloading.value = false;
    }
};
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-md max-h-[90vh] overflow-y-auto">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2 text-base sm:text-lg pr-6">
                    <ImageDown class="h-5 w-5 text-blue-600 dark:text-blue-400 shrink-0" />
                    <span>{{ title }}</span>
                </DialogTitle>
                <DialogDescription class="text-xs sm:text-sm">
                    {{ description }}
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-4 py-2">
                <!-- Pilihan Mode Periode -->
                <div class="space-y-2">
                    <Label class="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                        Pilih Periode Unduhan
                    </Label>
                    <div class="grid grid-cols-3 gap-2">
                        <button
                            type="button"
                            @click="mode = 'bulan'"
                            class="flex flex-col items-center justify-center gap-1 rounded-xl border p-2.5 text-xs font-semibold transition-all cursor-pointer"
                            :class="
                                mode === 'bulan'
                                    ? 'border-blue-500 bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300 ring-1 ring-blue-400/40'
                                    : 'border-border bg-background hover:bg-muted/60 text-foreground'
                            "
                        >
                            <Calendar class="h-4 w-4" />
                            <span>Per Bulan</span>
                        </button>
                        <button
                            type="button"
                            @click="mode = 'kustom'"
                            class="flex flex-col items-center justify-center gap-1 rounded-xl border p-2.5 text-xs font-semibold transition-all cursor-pointer"
                            :class="
                                mode === 'kustom'
                                    ? 'border-blue-500 bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300 ring-1 ring-blue-400/40'
                                    : 'border-border bg-background hover:bg-muted/60 text-foreground'
                            "
                        >
                            <CalendarRange class="h-4 w-4" />
                            <span>Kustom</span>
                        </button>
                        <button
                            type="button"
                            @click="mode = 'tahun'"
                            class="flex flex-col items-center justify-center gap-1 rounded-xl border p-2.5 text-xs font-semibold transition-all cursor-pointer"
                            :class="
                                mode === 'tahun'
                                    ? 'border-blue-500 bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300 ring-1 ring-blue-400/40'
                                    : 'border-border bg-background hover:bg-muted/60 text-foreground'
                            "
                        >
                            <Calendar class="h-4 w-4" />
                            <span>Per Tahun</span>
                        </button>
                    </div>
                </div>

                <!-- Input Sesuai Mode -->
                <div class="rounded-xl border border-border/70 bg-muted/30 p-3.5 space-y-3">
                    <template v-if="mode === 'bulan'">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="space-y-1.5">
                                <Label for="foto_bulan" class="text-xs font-semibold">Bulan</Label>
                                <select
                                    id="foto_bulan"
                                    v-model="selectedMonth"
                                    class="h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    <option v-for="b in bulanOptions" :key="b.value" :value="b.value">
                                        {{ b.label }}
                                    </option>
                                </select>
                            </div>
                            <div class="space-y-1.5">
                                <Label for="foto_tahun_bulan" class="text-xs font-semibold">Tahun</Label>
                                <select
                                    id="foto_tahun_bulan"
                                    v-model="selectedYear"
                                    class="h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    <option v-for="y in availableYears" :key="y" :value="y">{{ y }}</option>
                                </select>
                            </div>
                        </div>
                    </template>

                    <template v-else-if="mode === 'kustom'">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="space-y-1.5">
                                <Label for="foto_start_date" class="text-xs font-semibold">Tanggal Mulai</Label>
                                <Input
                                    id="foto_start_date"
                                    type="date"
                                    v-model="startDate"
                                    class="h-10 w-full bg-background text-sm"
                                />
                            </div>
                            <div class="space-y-1.5">
                                <Label for="foto_end_date" class="text-xs font-semibold">Tanggal Sampai</Label>
                                <Input
                                    id="foto_end_date"
                                    type="date"
                                    v-model="endDate"
                                    class="h-10 w-full bg-background text-sm"
                                />
                            </div>
                        </div>
                    </template>

                    <template v-else>
                        <div class="space-y-1.5">
                            <Label for="foto_tahun_only" class="text-xs font-semibold">Tahun</Label>
                            <select
                                id="foto_tahun_only"
                                v-model="selectedYear"
                                class="h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <option v-for="y in availableYears" :key="y" :value="y">{{ y }}</option>
                            </select>
                        </div>
                    </template>
                </div>

                <!-- Info Format Nama File -->
                <div class="rounded-xl border border-blue-200 dark:border-blue-900/50 bg-blue-50/60 dark:bg-blue-950/30 p-3 text-xs text-blue-900 dark:text-blue-200 space-y-1">
                    <div class="font-semibold">Format Arsip Unduhan (.zip):</div>
                    <p class="text-[11px] opacity-90 leading-relaxed">
                        Setiap file foto dinamai <strong>Nama Guru-YYYY-MM-DD</strong> (contoh:
                        <code class="px-1 py-0.5 rounded bg-blue-100/80 dark:bg-blue-900/50">Budi Santoso-2026-12-15.jpg</code>)
                        dan otomatis menyertakan 1 foto per guru per hari.
                    </p>
                </div>
            </div>

            <DialogFooter class="gap-2 pt-2">
                <Button
                    type="button"
                    variant="outline"
                    class="w-full sm:w-auto cursor-pointer"
                    :disabled="isDownloading"
                    @click="emit('update:open', false)"
                >
                    Batal
                </Button>
                <Button
                    type="button"
                    class="w-full sm:w-auto bg-blue-600 hover:bg-blue-700 text-white gap-1.5 cursor-pointer"
                    :disabled="isDownloading"
                    @click="handleDownload"
                >
                    <Loader2 v-if="isDownloading" class="h-4 w-4 animate-spin" />
                    <Download v-else class="h-4 w-4" />
                    <span>{{ isDownloading ? 'Menyiapkan ZIP...' : 'Unduh Foto (.zip)' }}</span>
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
