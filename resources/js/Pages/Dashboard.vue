<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { __ } from '@/composables/useLang';

defineProps<{
    auth: {
        user: {
            id: string;
            name: string;
            email: string;
            is_admin: boolean;
            avatar?: string;
        };
    };
}>();
</script>

<template>
    <Head :title="__('Dashboard')" />

    <AuthenticatedLayout :auth="auth">
        <template #header>
            <h1 class="text-2xl font-semibold text-foreground">
                {{ __('Dashboard') }}
            </h1>
        </template>

        <div class="space-y-6">
            <h2 class="break-words text-3xl font-bold text-foreground">
                {{ __('Welcome, :name!', { name: auth.user.name }) }}
            </h2>
        </div>
    </AuthenticatedLayout>
</template>
