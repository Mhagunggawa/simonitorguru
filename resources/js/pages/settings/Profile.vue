<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { getInitials } from '@/composables/useInitials';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Pengaturan Profil',
                href: edit(),
            },
        ],
    },
});

const page = usePage<any>();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <Head title="Pengaturan Profil" />

    <h1 class="sr-only">Pengaturan Profil</h1>

    <div class="space-y-8">
        <!-- Profile Card -->
        <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900/60">
            <!-- Header with Avatar -->
            <div class="flex flex-col sm:flex-row sm:items-center gap-4 pb-5 mb-6 border-b border-slate-100 dark:border-slate-800">
                <div class="flex size-14 shrink-0 items-center justify-center rounded-2xl bg-[#79AE6F] text-white font-bold text-lg shadow-[0_4px_16px_rgb(121,174,111,0.25)]">
                    {{ getInitials(user?.name) }}
                </div>
                <div class="space-y-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 class="text-base font-bold text-slate-800 dark:text-slate-100">
                            {{ user?.name }}
                        </h2>
                        <span v-if="user?.role" class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-[#79AE6F]/10 text-[#79AE6F] border border-[#79AE6F]/20 uppercase">
                            {{ user.role }}
                        </span>
                        <span v-if="user?.status_pegawai" class="px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">
                            {{ user.status_pegawai }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Perbarui data diri dan alamat email akun Anda
                    </p>
                </div>
            </div>

            <Form
                v-bind="ProfileController.update.form()"
                class="space-y-5"
                v-slot="{ errors, processing }"
            >
                <!-- Name Field -->
                <div class="grid gap-2">
                    <Label for="name" class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                        Nama Lengkap
                    </Label>
                    <Input
                        id="name"
                        class="h-11 rounded-xl border-slate-200 focus:border-[#79AE6F] focus:ring focus:ring-[#79AE6F]/20 transition-all bg-slate-50/50 focus:bg-white dark:bg-slate-900 px-3.5"
                        name="name"
                        :default-value="user?.name"
                        required
                        autocomplete="name"
                        placeholder="Masukkan nama lengkap Anda"
                    />
                    <InputError class="mt-1" :message="errors.name" />
                </div>

                <!-- Email Field -->
                <div class="grid gap-2">
                    <Label for="email" class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                        Alamat Email
                    </Label>
                    <Input
                        id="email"
                        type="email"
                        class="h-11 rounded-xl border-slate-200 focus:border-[#79AE6F] focus:ring focus:ring-[#79AE6F]/20 transition-all bg-slate-50/50 focus:bg-white dark:bg-slate-900 px-3.5"
                        name="email"
                        :default-value="user?.email"
                        required
                        autocomplete="username"
                        placeholder="nama@email.com"
                    />
                    <InputError class="mt-1" :message="errors.email" />
                </div>

                <!-- Email Verification Notice -->
                <div v-if="page.props.mustVerifyEmail && !user?.email_verified_at" class="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200/60 dark:border-amber-800/40 text-amber-800 dark:text-amber-300 text-xs">
                    <p>
                        Alamat email Anda belum diverifikasi.
                        <Link
                            :href="send()"
                            as="button"
                            class="font-semibold underline underline-offset-4 hover:text-amber-950 dark:hover:text-amber-200 transition-colors"
                        >
                            Klik di sini untuk mengirim ulang email verifikasi.
                        </Link>
                    </p>

                    <div
                        v-if="page.props.status === 'verification-link-sent'"
                        class="mt-2 text-xs font-semibold text-emerald-600 dark:text-emerald-400"
                    >
                        Tautan verifikasi baru telah dikirim ke alamat email Anda.
                    </div>
                </div>

                <!-- Submit Button -->
                <div class="pt-2 flex items-center gap-4">
                    <Button
                        type="submit"
                        :disabled="processing"
                        data-test="update-profile-button"
                        class="h-11 rounded-xl bg-[#79AE6F] hover:bg-[#629458] text-white font-semibold px-6 shadow-sm transition-all duration-200 hover:-translate-y-0.5 active:translate-y-0"
                    >
                        <Spinner v-if="processing" class="mr-2 h-4 w-4" />
                        <span v-else>Simpan Perubahan</span>
                    </Button>
                </div>
            </Form>
        </div>

        <!-- Delete Account Card -->
        <DeleteUser />
    </div>
</template>
