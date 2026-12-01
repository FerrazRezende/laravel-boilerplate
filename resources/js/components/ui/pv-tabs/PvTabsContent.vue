<script setup lang="ts">
defineProps<{
    value: string;
    activeTab: string;
}>();
</script>

<template>
    <div
        v-show="activeTab === value"
        role="tabpanel"
        :id="`panel-${value}`"
        :aria-labelledby="`tab-${value}`"
        tabindex="0"
        class="animate-in fade-in-50 duration-200"
    >
        <slot />
    </div>
</template>
