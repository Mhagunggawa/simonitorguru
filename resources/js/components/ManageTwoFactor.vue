<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ShieldCheck } from '@lucide/vue';
import { onUnmounted, ref } from 'vue';
import TwoFactorRecoveryCodes from '@/components/TwoFactorRecoveryCodes.vue';
import TwoFactorSetupModal from '@/components/TwoFactorSetupModal.vue';
import { Button } from '@/components/ui/button';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { disable, enable } from '@/routes/two-factor';

export type Props = {
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
};

withDefaults(defineProps<Props>(), {
    canManageTwoFactor: false,
    requiresConfirmation: false,
    twoFactorEnabled: false,
});

const { hasSetupData, clearTwoFactorAuthData } = useTwoFactorAuth();
const showSetupModal = ref<boolean>(false);

onUnmounted(() => clearTwoFactorAuthData());
</script>

<template>
    <div v-if="canManageTwoFactor" class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900/60 space-y-6">
        <div class="flex items-center justify-between pb-5 border-b border-slate-100 dark:border-slate-800">
            <div class="flex items-center gap-3.5">
                <div class="flex size-10 items-center justify-center rounded-xl bg-blue-50 dark:bg-blue-950/40 text-blue-600 dark:text-blue-400">
                    <ShieldCheck class="size-5" />
                </div>
                <div>
                    <h2 class="text-base font-bold text-slate-800 dark:text-slate-100">
                        Autentikasi Dua Faktor (2FA)
                    </h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Tambahkan lapisan keamanan ekstra untuk melindungi akun Anda
                    </p>
                </div>
            </div>
            <span
                :class="[
                    'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold',
                    twoFactorEnabled
                        ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300'
                        : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400'
                ]"
            >
                <span class="size-1.5 rounded-full" :class="twoFactorEnabled ? 'bg-emerald-500' : 'bg-slate-400'"></span>
                {{ twoFactorEnabled ? 'Aktif' : 'Nonaktif' }}
            </span>
        </div>

        <div
            v-if="!twoFactorEnabled"
            class="flex flex-col items-start justify-start space-y-4"
        >
            <p class="text-sm text-slate-600 dark:text-slate-400 leading-relaxed">
                Saat mengaktifkan autentikasi dua faktor, Anda akan diminta memasukkan PIN keamanan (kode verifikasi TOTP) setiap kali login. Kode ini dapat diperoleh dari aplikasi autentikator di ponsel Anda (seperti Google Authenticator).
            </p>

            <div>
                <Button
                    v-if="hasSetupData"
                    @click="showSetupModal = true"
                    class="h-10 rounded-xl bg-[#79AE6F] hover:bg-[#629458] text-white font-semibold px-5 shadow-sm transition-all duration-200"
                >
                    <ShieldCheck class="mr-2 size-4" />Lanjutkan Pengaturan
                </Button>
                <Form
                    v-else
                    v-bind="enable.form()"
                    @success="showSetupModal = true"
                    #default="{ processing }"
                >
                    <Button
                        type="submit"
                        :disabled="processing"
                        class="h-10 rounded-xl bg-[#79AE6F] hover:bg-[#629458] text-white font-semibold px-5 shadow-sm transition-all duration-200"
                    >
                        Aktifkan 2FA
                    </Button>
                </Form>
            </div>
        </div>

        <div v-else class="flex flex-col items-start justify-start space-y-5">
            <p class="text-sm text-slate-600 dark:text-slate-400 leading-relaxed">
                Autentikasi dua faktor saat ini aktif. Anda akan diminta memasukkan kode 6 digit dari aplikasi autentikator di ponsel Anda saat login.
            </p>

            <div class="relative inline">
                <Form v-bind="disable.form()" #default="{ processing }">
                    <Button
                        variant="destructive"
                        type="submit"
                        :disabled="processing"
                        class="h-10 rounded-xl font-semibold px-5 shadow-sm"
                    >
                        Nonaktifkan 2FA
                    </Button>
                </Form>
            </div>

            <TwoFactorRecoveryCodes />
        </div>

        <TwoFactorSetupModal
            v-model:isOpen="showSetupModal"
            :requiresConfirmation="requiresConfirmation"
            :twoFactorEnabled="twoFactorEnabled"
        />
    </div>
</template>
