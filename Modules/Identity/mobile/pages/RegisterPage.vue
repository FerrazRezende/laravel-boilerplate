<script setup lang="ts">
import { reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { errorMessages } from '@/lib/api';
import { __ } from '@/lib/i18n';
import { register } from '../api';

const router = useRouter();
const form = reactive({ name: '', email: '', password: '', password_confirmation: '' });
const errors = ref<string[]>([]);
const submitting = ref(false);

async function submit() {
    submitting.value = true;
    errors.value = [];

    try {
        await register(form);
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
                <CardTitle>{{ __('Create account') }}</CardTitle>
                <CardDescription>{{ __('Fill in the data to create your account') }}</CardDescription>
            </CardHeader>
            <CardContent>
                <form class="flex flex-col gap-4" @submit.prevent="submit">
                    <div class="flex flex-col gap-2">
                        <Label for="name">{{ __('Name') }}</Label>
                        <Input id="name" v-model="form.name" autocomplete="name" required :placeholder="__('Enter your name')" />
                    </div>
                    <div class="flex flex-col gap-2">
                        <Label for="email">{{ __('Email') }}</Label>
                        <Input id="email" v-model="form.email" type="email" autocomplete="email" required :placeholder="__('Enter your email')" />
                    </div>
                    <div class="flex flex-col gap-2">
                        <Label for="password">{{ __('Password') }}</Label>
                        <Input id="password" v-model="form.password" type="password" autocomplete="new-password" required :placeholder="__('Enter your password')" />
                    </div>
                    <div class="flex flex-col gap-2">
                        <Label for="password_confirmation">{{ __('Confirm password') }}</Label>
                        <Input id="password_confirmation" v-model="form.password_confirmation" type="password" autocomplete="new-password" required />
                    </div>
                    <p v-for="message in errors" :key="message" class="text-destructive text-sm">{{ message }}</p>
                    <Button type="submit" :disabled="submitting">{{ submitting ? __('Loading...') : __('Create account') }}</Button>
                    <p class="text-muted-foreground text-center text-sm">
                        {{ __('Already have an account?') }}
                        <RouterLink :to="{ name: 'login' }" class="text-foreground underline">{{ __('Sign in') }}</RouterLink>
                    </p>
                </form>
            </CardContent>
        </Card>
    </main>
</template>
