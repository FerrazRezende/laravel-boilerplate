<script setup lang="ts">
import { useRouter } from 'vue-router';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { __ } from '@/lib/i18n';
import { clearCache } from '@/lib/query';
import { clearToken } from '@/lib/token';
import { logout } from '../api';
import { useSession } from '../useSession';

const router = useRouter();
const { session, isLoading, failed, showingSavedData } = useSession();

async function signOut() {
    await logout().catch(() => null);
    clearToken();
    await clearCache();
    await router.push({ name: 'login' });
}
</script>

<template>
    <main class="mx-auto flex min-h-screen max-w-md flex-col gap-4 p-4">
        <p v-if="failed" class="text-destructive text-sm">{{ __('Error') }}</p>
        <p v-else-if="isLoading" class="text-muted-foreground text-sm">{{ __('Loading...') }}</p>
        <template v-else-if="session">
            <p v-if="showingSavedData" class="text-muted-foreground bg-muted rounded-md p-2 text-sm">{{ __('Showing the last saved data.') }}</p>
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
