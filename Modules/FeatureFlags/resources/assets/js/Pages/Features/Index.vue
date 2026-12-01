<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { __ } from '@/composables/useLang';
import { ref } from 'vue';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Badge } from '@/components/ui/badge';
import { Switch } from '@/components/ui/switch';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import type { Feature, FeatureCollection } from '@/types/feature';
import { useToast } from '@/composables/useToast';
import { useServerError } from '@/composables/useServerError';

defineProps<{
    features: FeatureCollection;
    can: { update: boolean };
}>();

const toggling = ref<string | null>(null);
const toast = useToast();
const errorMessage = useServerError();

const toggleFeature = (feature: Feature): void => {
    toggling.value = feature.name;

    const url = feature.is_active
        ? route('system.features.deactivate', feature.name)
        : route('system.features.activate', feature.name);

    // Turning a flag off keeps its rollout; turning it back on must resume
    // that same rollout instead of silently widening it to everyone.
    const strategy = feature.strategy === 'inactive' ? 'all' : feature.strategy;

    router.post(url, {
        strategy,
        percentage: feature.percentage,
        user_ids: feature.user_ids,
    }, {
        preserveScroll: true,
        only: ['features'],
        onSuccess: () => {
            const message = feature.is_active
                ? __('Feature disabled successfully')
                : __('Feature enabled successfully');
            toast.success(message);
        },
        onError: (errors) => {
            const fallback = feature.is_active
                ? __('Error deactivating feature')
                : __('Error activating feature');
            toast.error(errorMessage(errors, fallback));
        },
        onFinish: () => {
            toggling.value = null;
        },
    });
};

const getStrategyBadgeVariant = (strategy: string): 'default' | 'secondary' | 'outline' => {
    if (strategy === 'all') return 'default';
    if (strategy === 'inactive') return 'outline';
    return 'secondary';
};
</script>

<template>
    <Head :title="__('Feature Flags')" />

    <AuthenticatedLayout :auth="$page.props.auth">
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-2xl font-semibold text-foreground">
                        {{ __('Feature Flags') }}
                    </h2>
                    <p class="text-sm text-muted-foreground mt-1">
                        {{ __('Manage available features') }}
                    </p>
                </div>
            </div>
        </template>

        <div class="bg-card shadow-sm rounded-lg border border-border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead class="w-[200px]">{{ __('Feature') }}</TableHead>
                        <TableHead>{{ __('Description') }}</TableHead>
                        <TableHead class="w-[100px]">{{ __('Status') }}</TableHead>
                        <TableHead class="w-[150px]">{{ __('Strategy') }}</TableHead>
                        <TableHead class="w-[100px]">{{ __('Rollout') }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow
                        v-for="feature in features.data"
                        :key="feature.name"
                    >
                        <TableCell class="font-medium">
                            <Link
                                :href="route('system.features.show', feature.name)"
                                class="hover:underline"
                            >
                                {{ feature.display_name }}
                            </Link>
                        </TableCell>
                        <TableCell class="text-muted-foreground">
                            {{ feature.description }}
                        </TableCell>
                        <TableCell>
                            <Switch
                                :model-value="feature.is_active"
                                :disabled="!can.update || toggling === feature.name"
                                :aria-label="feature.display_name"
                                @update:model-value="toggleFeature(feature)"
                            />
                        </TableCell>
                        <TableCell>
                            <Badge :variant="getStrategyBadgeVariant(feature.strategy)">
                                {{ feature.strategy_label }}
                            </Badge>
                        </TableCell>
                        <TableCell>
                            <span v-if="feature.strategy === 'percentage'" class="text-sm">
                                {{ feature.percentage }}%
                            </span>
                            <span v-else-if="feature.strategy === 'all'" class="text-sm text-green-700 dark:text-green-400">
                                100%
                            </span>
                            <span v-else class="text-sm text-muted-foreground">
                                -
                            </span>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
    </AuthenticatedLayout>
</template>
