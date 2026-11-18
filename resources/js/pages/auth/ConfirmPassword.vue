<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, ShieldCheck } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { dashboard } from '@/routes';
import { store } from '@/routes/password/confirm';

defineOptions({
    layout: {
        title: 'Konfirmasi Password',
        description:
            'Ini adalah area aman aplikasi. Silakan konfirmasi password Anda untuk melanjutkan.',
    },
});
</script>

<template>
    <Head title="Konfirmasi Password" />

    <Form
        v-bind="store.form()"
        reset-on-success
        v-slot="{ errors, processing }"
        class="flex flex-col gap-5 mt-2"
    >
        <!-- Security Notice -->
        <div class="flex items-start gap-3 p-3.5 rounded-xl bg-[#79AE6F]/10 border border-[#79AE6F]/20 text-slate-700 dark:text-slate-300 text-xs leading-relaxed">
            <ShieldCheck class="size-5 shrink-0 text-[#79AE6F] mt-0.5" />
            <span>Demi keamanan, silakan masukkan password Anda untuk memverifikasi identitas sebelum melanjutkan.</span>
        </div>

        <div class="grid gap-5">
            <!-- Password Input -->
            <div class="grid gap-2">
                <Label for="password" class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                    Password
                </Label>
                <PasswordInput
                    id="password"
                    name="password"
                    class="h-12 rounded-xl border-slate-200 focus:border-[#79AE6F] focus:ring focus:ring-[#79AE6F]/20 transition-all bg-slate-50/50 focus:bg-white dark:bg-slate-900 px-4"
                    required
                    autocomplete="current-password"
                    placeholder="Masukkan password Anda"
                    autofocus
                />

                <InputError :message="errors.password" />
            </div>

            <!-- Submit Button -->
            <Button
                type="submit"
                class="mt-2 h-12 w-full rounded-xl bg-[#79AE6F] hover:bg-[#629458] text-white font-bold text-[15px] shadow-[0_6px_20px_rgb(121,174,111,0.25)] transition-all duration-300 hover:-translate-y-0.5 active:translate-y-0"
                :disabled="processing"
                data-test="confirm-password-button"
            >
                <Spinner v-if="processing" class="mr-2 h-4 w-4" />
                <span v-else>Konfirmasi Password</span>
            </Button>

            <!-- Back to Dashboard -->
            <div class="text-center mt-1">
                <Link
                    :href="dashboard()"
                    class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 hover:text-[#79AE6F] dark:hover:text-[#79AE6F] transition-colors"
                >
                    <ArrowLeft class="size-4" />
                    <span>Kembali ke Dashboard</span>
                </Link>
            </div>
        </div>
    </Form>
</template>
