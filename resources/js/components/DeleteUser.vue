<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { AlertTriangle, Trash2 } from '@lucide/vue';
import { useTemplateRef } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

const passwordInput = useTemplateRef('passwordInput');
</script>

<template>
    <div class="rounded-2xl border border-red-200/80 bg-white p-6 shadow-sm dark:border-red-950/40 dark:bg-slate-900/60 space-y-6">
        <div class="flex items-center gap-3.5 pb-5 border-b border-red-100 dark:border-red-950/40">
            <div class="flex size-10 items-center justify-center rounded-xl bg-red-50 dark:bg-red-950/40 text-red-600 dark:text-red-400">
                <Trash2 class="size-5" />
            </div>
            <div>
                <h2 class="text-base font-bold text-red-700 dark:text-red-400">
                    Hapus Akun
                </h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Hapus akun Anda secara permanen beserta semua data terkait
                </p>
            </div>
        </div>

        <div class="flex items-start gap-3 p-4 rounded-xl bg-red-50/70 border border-red-200/60 dark:bg-red-950/20 dark:border-red-900/30 text-red-800 dark:text-red-300 text-xs leading-relaxed">
            <AlertTriangle class="size-4 shrink-0 text-red-600 dark:text-red-400 mt-0.5" />
            <div>
                <p class="font-semibold mb-0.5">Peringatan Penting</p>
                <p>Tindakan ini bersifat permanen dan tidak dapat dipulihkan. Harap berhati-hati sebelum melanjutkan.</p>
            </div>
        </div>

        <div>
            <Dialog>
                <DialogTrigger as-child>
                    <Button
                        variant="destructive"
                        data-test="delete-user-button"
                        class="h-10 rounded-xl font-semibold px-5 shadow-sm"
                    >
                        Hapus Akun
                    </Button>
                </DialogTrigger>
                <DialogContent class="sm:max-w-md">
                    <Form
                        v-bind="ProfileController.destroy.form()"
                        reset-on-success
                        @error="() => passwordInput?.focus()"
                        :options="{
                            preserveScroll: true,
                        }"
                        class="space-y-6"
                        v-slot="{ errors, processing, reset, clearErrors }"
                    >
                        <DialogHeader class="space-y-2">
                            <DialogTitle class="text-lg font-bold text-slate-800 dark:text-slate-100">
                                Apakah Anda yakin ingin menghapus akun?
                            </DialogTitle>
                            <DialogDescription class="text-sm text-slate-500 dark:text-slate-400 leading-relaxed">
                                Setelah akun dihapus, seluruh data dan riwayat aktivitas Anda akan dihapus secara permanen dari sistem. Silakan masukkan password Anda untuk mengonfirmasi.
                            </DialogDescription>
                        </DialogHeader>

                        <div class="grid gap-2">
                            <Label for="password" class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                                Password Konfirmasi
                            </Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                ref="passwordInput"
                                placeholder="Masukkan password Anda untuk konfirmasi"
                                class="h-11 rounded-xl border-slate-200 focus:border-red-500 focus:ring focus:ring-red-500/20 transition-all bg-slate-50/50 focus:bg-white dark:bg-slate-900 px-3.5"
                            />
                            <InputError :message="errors.password" />
                        </div>

                        <DialogFooter class="gap-2 sm:gap-0">
                            <DialogClose as-child>
                                <Button
                                    variant="outline"
                                    class="h-10 rounded-xl"
                                    @click="
                                        () => {
                                            clearErrors();
                                            reset();
                                        }
                                    "
                                >
                                    Batal
                                </Button>
                            </DialogClose>

                            <Button
                                type="submit"
                                variant="destructive"
                                :disabled="processing"
                                data-test="confirm-delete-user-button"
                                class="h-10 rounded-xl font-semibold"
                            >
                                <Spinner v-if="processing" class="mr-2 h-4 w-4" />
                                <span v-else>Hapus Akun Saya</span>
                            </Button>
                        </DialogFooter>
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    </div>
</template>
