<script setup lang="ts">
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { __ } from '@/composables/useLang';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Head, useForm } from '@inertiajs/vue3';

const props = withDefaults(defineProps<{
    email: string;
    token: string;
    submitUrl?: string;
    heading?: string;
}>(), {
    submitUrl: () => route('password.store'),
    heading: undefined,
});

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(props.submitUrl, {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head :title="heading ?? __('Reset Password')" />

        <h2 v-if="heading" class="mb-4 text-lg font-medium text-foreground">
            {{ heading }}
        </h2>

        <form @submit.prevent="submit" class="space-y-4">
            <div class="space-y-2">
                <Label for="email">{{ __('Email') }}</Label>
                <Input
                    id="email"
                    type="email"
                    v-model="form.email"
                    required
                    autofocus
                    autocomplete="username"
                                :aria-invalid="!!form.errors.email"
                                :aria-describedby="form.errors.email ? 'email-error' : undefined"
                />
                <p v-if="form.errors.email" id="email-error" role="alert" class="text-sm text-destructive">
                    {{ form.errors.email }}
                </p>
            </div>

            <div class="space-y-2">
                <Label for="password">{{ __('Password') }}</Label>
                <Input
                    id="password"
                    type="password"
                    v-model="form.password"
                    required
                    autocomplete="new-password"
                                :aria-invalid="!!form.errors.password"
                                :aria-describedby="form.errors.password ? 'password-error' : undefined"
                />
                <p v-if="form.errors.password" id="password-error" role="alert" class="text-sm text-destructive">
                    {{ form.errors.password }}
                </p>
            </div>

            <div class="space-y-2">
                <Label for="password_confirmation">{{ __('Confirm Password') }}</Label>
                <Input
                    id="password_confirmation"
                    type="password"
                    v-model="form.password_confirmation"
                    required
                    autocomplete="new-password"
                                :aria-invalid="!!form.errors.password_confirmation"
                                :aria-describedby="form.errors.password_confirmation ? 'password_confirmation-error' : undefined"
                />
                <p v-if="form.errors.password_confirmation" id="password_confirmation-error" role="alert" class="text-sm text-destructive">
                    {{ form.errors.password_confirmation }}
                </p>
            </div>

            <div class="flex items-center justify-end">
                <Button
                    type="submit"
                    :disabled="form.processing"
                >
                    {{ __('Reset Password') }}
                </Button>
            </div>
        </form>
    </GuestLayout>
</template>
