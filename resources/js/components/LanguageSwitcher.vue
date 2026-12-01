<script setup lang="ts">
import { ref } from 'vue';
import { onClickOutside } from '@vueuse/core';
import { Globe } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { __, useLang } from '@/composables/useLang';

const { availableLocales, currentLocale, setLocale } = useLang();
const open = ref(false);
const root = ref<HTMLElement | null>(null);

onClickOutside(root, () => (open.value = false));
</script>

<template>
    <div ref="root" class="relative">
        <Button
            variant="ghost"
            size="icon"
            :title="__('Change language')"
            :aria-label="__('Change language')"
            :aria-expanded="open"
            aria-haspopup="menu"
            @click="open = !open"
        >
            <Globe class="h-5 w-5" />
        </Button>

        <div
            v-if="open"
            role="menu"
            class="absolute right-0 top-full z-50 mt-2 w-40 rounded-lg border border-border bg-popover p-1 shadow-lg"
        >
            <button
                v-for="lang in availableLocales"
                :key="lang.code"
                type="button"
                role="menuitem"
                class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-sm text-popover-foreground transition-colors hover:bg-accent"
                :class="{ 'bg-accent': currentLocale?.code === lang.code }"
                :lang="lang.code"
                @click="setLocale(lang.code); open = false"
            >
                <span>{{ lang.flag }}</span>
                <span>{{ lang.label }}</span>
            </button>
        </div>
    </div>
</template>
