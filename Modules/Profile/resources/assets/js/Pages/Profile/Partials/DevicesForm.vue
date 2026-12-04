<script setup>
import { Button } from '@/components/ui/button';
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const devices = computed(() => usePage().props.devices ?? []);

const lastUsed = (device) =>
    device.last_used_at
        ? __('Last used :date', { date: new Date(device.last_used_at).toLocaleString() })
        : __('Never used');

const revoke = (device) => router.delete(route('profile.devices.destroy', device.id), { preserveScroll: true });
const revokeAll = () => router.delete(route('profile.devices.destroy-all'), { preserveScroll: true });
</script>

<template>
    <section>
        <header>
            <h2 class="text-lg font-medium text-foreground">
                {{ __('Connected devices') }}
            </h2>

            <p class="mt-1 text-sm text-muted-foreground">
                {{ __('Apps signed in to your account with an access token. Revoke the ones you no longer use.') }}
            </p>
        </header>

        <p v-if="devices.length === 0" class="mt-6 text-sm text-muted-foreground">
            {{ __('No connected devices.') }}
        </p>

        <ul v-else class="mt-6 divide-y divide-border">
            <li v-for="device in devices" :key="device.id" class="flex items-center justify-between gap-4 py-3">
                <div class="min-w-0">
                    <p class="truncate text-sm font-medium text-foreground">{{ device.name }}</p>
                    <p class="text-xs text-muted-foreground">{{ lastUsed(device) }}</p>
                </div>

                <Button variant="outline" size="sm" @click="revoke(device)">{{ __('Revoke') }}</Button>
            </li>
        </ul>

        <div v-if="devices.length > 1" class="mt-6">
            <Button variant="destructive" @click="revokeAll">{{ __('Revoke all') }}</Button>
        </div>
    </section>
</template>
