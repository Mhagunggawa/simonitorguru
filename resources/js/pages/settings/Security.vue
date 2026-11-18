<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { LockKeyhole } from '@lucide/vue';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import InputError from '@/components/InputError.vue';
import type { Props as ManageTwoFactorProps } from '@/components/ManageTwoFactor.vue';
import ManageTwoFactor from '@/components/ManageTwoFactor.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { edit } from '@/routes/security';

type Props = {
    passwordRules: string;
    canManagePasskeys?: boolean;
    passkeys?: any[];
} & ManageTwoFactorProps;

const props = defineProps<Props>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Pengaturan Keamanan',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Pengaturan Keamanan" />

    <h1 class="sr-only">Pengaturan Keamanan</h1>

    <div class="space-y-8">
        <!-- Update Password Card -->
        <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900/60">
            <div class="flex items-center gap-3.5 pb-5 mb-6 border-b border-slate-100 dark:border-slate-800">
                <div class="flex size-10 items-center justify-center rounded-xl bg-[#79AE6F]/10 text-[#79AE6F]">
                    <LockKeyhole class="size-5" />
                </div>
                <div>
                    <h2 class="text-base font-bold text-slate-800 dark:text-slate-100">
                        Perbarui Password
                    </h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Pastikan akun Anda menggunakan kombinasi password yang kuat dan aman
                    </p>
                </div>
            </div>

            <Form
                v-bind="SecurityController.update.form()"
                :options="{
                    preserveScroll: true,
                }"
                reset-on-success
                :reset-on-error="[
                    'password',
                    'password_confirmation',
                    'current_password',
                ]"
                class="space-y-5"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-2">
                    <Label for="current_password" class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                        Password Saat Ini
                    </Label>
                    <PasswordInput
                        id="current_password"
                        name="current_password"
                        class="h-11 rounded-xl border-slate-200 focus:border-[#79AE6F] focus:ring focus:ring-[#79AE6F]/20 transition-all bg-slate-50/50 focus:bg-white dark:bg-slate-900 px-3.5"
                        autocomplete="current-password"
                        placeholder="Masukkan password saat ini"
                    />
                    <InputError :message="errors.current_password" />
                </div>

                <div class="grid gap-2">
                    <Label for="password" class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                        Password Baru
                    </Label>
                    <PasswordInput
                        id="password"
                        name="password"
                        class="h-11 rounded-xl border-slate-200 focus:border-[#79AE6F] focus:ring focus:ring-[#79AE6F]/20 transition-all bg-slate-50/50 focus:bg-white dark:bg-slate-900 px-3.5"
                        autocomplete="new-password"
                        placeholder="Masukkan password baru"
                        :passwordrules="props.passwordRules"
                    />
                    <InputError :message="errors.password" />
                </div>

                <div class="grid gap-2">
                    <Label for="password_confirmation" class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                        Konfirmasi Password Baru
                    </Label>
                    <PasswordInput
                        id="password_confirmation"
                        name="password_confirmation"
                        class="h-11 rounded-xl border-slate-200 focus:border-[#79AE6F] focus:ring focus:ring-[#79AE6F]/20 transition-all bg-slate-50/50 focus:bg-white dark:bg-slate-900 px-3.5"
                        autocomplete="new-password"
                        placeholder="Ketik ulang password baru"
                        :passwordrules="props.passwordRules"
                    />
                    <InputError :message="errors.password_confirmation" />
                </div>

                <div class="pt-2 flex items-center gap-4">
                    <Button
                        type="submit"
                        :disabled="processing"
                        data-test="update-password-button"
                        class="h-11 rounded-xl bg-[#79AE6F] hover:bg-[#629458] text-white font-semibold px-6 shadow-sm transition-all duration-200 hover:-translate-y-0.5 active:translate-y-0"
                    >
                        <Spinner v-if="processing" class="mr-2 h-4 w-4" />
                        <span v-else>Simpan Perubahan</span>
                    </Button>
                </div>
            </Form>
        </div>

        <!-- Two-Factor Authentication Card -->
        <ManageTwoFactor
            :canManageTwoFactor="canManageTwoFactor"
            :requiresConfirmation="requiresConfirmation"
            :twoFactorEnabled="twoFactorEnabled"
        />
    </div>
</template>
