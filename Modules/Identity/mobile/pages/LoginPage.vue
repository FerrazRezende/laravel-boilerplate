<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { errorMessages } from '@/lib/api';
import { __ } from '@/lib/i18n';
import { login } from '../api';

const router = useRouter();
const email = ref('');
const password = ref('');
const errors = ref<string[]>([]);
const submitting = ref(false);

async function submit() {
    submitting.value = true;
    errors.value = [];

    try {
        await login(email.value, password.value);
        await router.push({ name: 'dashboard' });
    } catch (error) {
        errors.value = errorMessages(error);
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <main class="flex min-h-screen items-center justify-center p-4">
        <Card class="w-full max-w-sm">
            <CardHeader>
                <CardTitle>{{ __('Sign in to your account') }}</CardTitle>
                <CardDescription>{{ __('Enter your credentials to access') }}</CardDescription>
            </CardHeader>
            <CardContent>
                <form class="flex flex-col gap-4" @submit.prevent="submit">
                    <div class="flex flex-col gap-2">
                        <Label for="email">{{ __('Email') }}</Label>
                        <Input id="email" v-model="email" type="email" autocomplete="email" required :placeholder="__('Enter your email')" />
                    </div>
                    <div class="flex flex-col gap-2">
                        <Label for="password">{{ __('Password') }}</Label>
                        <Input id="password" v-model="password" type="password" autocomplete="current-password" required :placeholder="__('Enter your password')" />
                    </div>
                    <p v-for="message in errors" :key="message" class="text-destructive text-sm">{{ message }}</p>
                    <Button type="submit" :disabled="submitting">{{ submitting ? __('Signing in...') : __('Sign in') }}</Button>
                    <p class="text-muted-foreground text-center text-sm">
                        {{ __("Don't have an account?") }}
                        <RouterLink :to="{ name: 'register' }" class="text-foreground underline">{{ __('Create account') }}</RouterLink>
                    </p>
                </form>
            </CardContent>
        </Card>
    </main>
</template>
