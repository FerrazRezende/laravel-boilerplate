<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { __ } from '@/composables/useLang';

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

const props = defineProps<{
    links: PaginationLink[];
    currentPage: number;
    lastPage: number;
}>();

const previousUrl = computed(() => props.links[0]?.url ?? null);
const nextUrl = computed(() => props.links[props.links.length - 1]?.url ?? null);
</script>

<template>
    <div v-if="lastPage > 1" class="flex items-center justify-between gap-3">
        <p class="text-sm text-muted-foreground">
            {{ __('Page :current of :last', { current: currentPage, last: lastPage }) }}
        </p>

        <div class="flex items-center gap-2">
            <Link v-if="previousUrl" :href="previousUrl">
                <Button variant="outline" size="sm">{{ __('Previous') }}</Button>
            </Link>
            <Button v-else variant="outline" size="sm" disabled>{{ __('Previous') }}</Button>

            <Link v-if="nextUrl" :href="nextUrl">
                <Button variant="outline" size="sm">{{ __('Next') }}</Button>
            </Link>
            <Button v-else variant="outline" size="sm" disabled>{{ __('Next') }}</Button>
        </div>
    </div>
</template>
