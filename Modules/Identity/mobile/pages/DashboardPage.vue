<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { ApiError } from '@/lib/api';
import { __ } from '@/lib/i18n';
import { clearToken } from '@/lib/token';
import { fetchSession, logout, type Session } from '../api';

const router = useRouter();
const session = ref<Session | null>(null);
const failed = ref(false);

onMounted(async () => {
    try {
        session.value = await fetchSession();
    } catch (error) {
        // A 401 is already handled by the shell, which sends the user to login.
        failed.value = !(error instanceof ApiError && error.status === 401);
    }
});

async function signOut() {
    await logout().catch(() => null);
    clearToken();
    await router.push({ name: 'login' });
}
</script>

<template>
    <main class="mx-auto flex min-h-screen max-w-md flex-col gap-4 p-4">
        <p v-if="failed" class="text-destructive text-sm">{{ __('Error') }}</p>
        <p v-else-if="!session" class="text-muted-foreground text-sm">{{ __('Loading...') }}</p>
        <template v-else>
            <Card>
                <CardHeader>
                    <CardTitle>{{ __('Welcome, :name!', { name: session.user.name }) }}</CardTitle>
                    <CardDescription>{{ session.user.email }}</CardDescription>
                </CardHeader>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle>{{ __('Permissions') }}</CardTitle>
                </CardHeader>
                <CardContent class="text-sm">{{ session.permissions.join(', ') }}</CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle>{{ __('Features') }}</CardTitle>
                </CardHeader>
                <CardContent class="text-sm">{{ session.features.join(', ') }}</CardContent>
            </Card>
            <Button variant="outline" @click="signOut">{{ __('Sign out') }}</Button>
        </template>
    </main>
</template>
