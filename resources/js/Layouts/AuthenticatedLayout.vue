<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import NotificationCenter from '@modules/Identity/resources/assets/js/components/NotificationCenter.vue';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import StatusPickerDropdown from '@modules/Presence/resources/assets/js/components/StatusPickerDropdown.vue';
import {
    Sun,
    Moon,
    LogOut,
    PanelLeftClose,
    PanelLeft,
    Layers,
    Menu,
} from '@lucide/vue';
import ImpersonateBanner from '@modules/Permissions/resources/assets/js/components/ImpersonateBanner.vue';
import ChatBubble from '@modules/Ai/resources/assets/js/components/ChatBubble.vue';
import { useDarkMode } from '@/composables/useDarkMode';
import { useLang, __ } from '@/composables/useLang';
import { usePermissions } from '@/composables/usePermissions';
import { useUserStatus } from '@modules/Presence/resources/assets/js/composables/useUserStatus';
import { ensureOnlinePresenceJoined } from '@modules/Presence/resources/assets/js/composables/useOnlinePresence';
import { ensureIdleAwayWatching } from '@modules/Presence/resources/assets/js/composables/useIdleAway';
import { navigation, type NavItem } from '@/lib/navigation';
import { useToast } from '@/composables/useToast';
import { ref, computed, onMounted, watch } from 'vue';
import type { UserStatus } from '@modules/Presence/resources/assets/js/types/user-status';

const { refreshStatus } = useUserStatus();

onMounted(async () => {
  // The admin is only looking through the target's eyes: joining presence or
  // writing a status here would mark someone who never logged in as online.
  if (impersonating.value?.is_impersonating) return;

  // This layout is a component wrapped inside every page rather than an
  // Inertia persistent layout, so it remounts on every navigation. Joining
  // here is safe to repeat: it's a one-time-per-session no-op after the
  // first call — see useOnlinePresence.ts for why it has to be guarded there
  // rather than by anything Vue's lifecycle gives us.
  ensureOnlinePresenceJoined();
  ensureIdleAwayWatching();

  // Only read the status the user chose. Forcing "online" here overwrote a
  // deliberate "offline", and the presence channel already answers whether
  // the browser is connected.
  await refreshStatus();
});

defineProps<{
    auth: {
        user: {
            id: string;
            name: string;
            email: string;
            is_admin: boolean;
            avatar?: string;
        };
    };
    userStatus?: UserStatus;
    title?: string;
}>();

const page = usePage();
const activeFeatures = computed(() => page.props.activeFeatures as string[] | undefined);
const impersonating = computed(() => page.props.impersonating as {
    is_impersonating: boolean;
    original_user_id?: number | null;
    original_user?: { name: string; email: string } | null;
    target_user?: { name: string; email: string };
} | undefined);

const { isDark, toggleDark } = useDarkMode();
const { hasPermission } = usePermissions();
const collapsed = ref(false);
const mobileOpen = ref(false);
const toast = useToast();

let lastFlashMessage: string | null = null;
watch(
    () => (page.props as { flash?: { message?: string | null; messageType?: string | null } }).flash,
    (flash) => {
        if (!flash?.message || flash.message === lastFlashMessage) return;

        lastFlashMessage = flash.message;
        const type = flash.messageType ?? 'success';
        const show = ['success', 'error', 'warning', 'info'].includes(type) ? type : 'success';
        toast[show as 'success' | 'error' | 'warning' | 'info'](flash.message);
    },
    { immediate: true, deep: true },
);

const visibleNav = computed(() => {
    const user = (page.props.auth as { user?: { is_admin?: boolean } } | undefined)?.user;
    const features = activeFeatures.value ?? [];

    return navigation.filter((item) => {
        if (item.adminOnly && user?.is_admin !== true) return false;
        if (item.feature && !features.includes(item.feature)) return false;

        // Admins bypass RBAC, matching how the policies decide.
        if (item.permission && user?.is_admin !== true && !hasPermission(item.permission)) {
            return false;
        }

        return true;
    });
});

const isCurrent = (item: NavItem): boolean => {
    const patterns = item.active ?? item.route;

    return (Array.isArray(patterns) ? patterns : [patterns]).some((pattern) =>
        route().current(pattern),
    );
};

const toggleSidebar = () => {
    collapsed.value = !collapsed.value;
};

const initials = (name: string): string => {
    return name
        .split(' ')
        .map((n) => n[0])
        .join('')
        .toUpperCase()
        .slice(0, 2);
};
</script>

<template>
    <Head :title="title" />

    <a
        href="#main-content"
        class="sr-only rounded-md bg-primary px-4 py-2 text-primary-foreground focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-[60]"
    >
        {{ __('Skip to content') }}
    </a>

    <div class="flex min-h-screen bg-background">
        <!-- Sidebar -->
        <aside
            :class="[
                'fixed left-0 top-0 z-40 hidden h-screen border-r border-border bg-card transition-all duration-300 lg:flex lg:flex-col',
                collapsed ? 'w-16' : 'w-64',
            ]"
        >
            <!-- Header -->
            <div
                :class="[
                    'flex h-16 items-center border-b border-border',
                    collapsed ? 'px-2 justify-center' : 'px-4 gap-3',
                ]"
            >
                <Button
                    variant="ghost"
                    size="icon"
                    class="h-9 w-9 shrink-0"
                    :aria-label="__('Toggle sidebar')"
                    :aria-expanded="!collapsed"
                    @click="toggleSidebar"
                >
                    <PanelLeftClose v-if="!collapsed" class="h-4 w-4" />
                    <PanelLeft v-else class="h-4 w-4" />
                </Button>

                <div
                    v-if="!collapsed"
                    class="flex h-9 w-9 items-center justify-center rounded-lg bg-primary"
                >
                    <Layers class="h-5 w-5 text-primary-foreground" />
                </div>
                <span
                    v-if="!collapsed"
                    class="text-lg font-semibold text-foreground"
                >
                    Boilerplate
                </span>
            </div>

            <!-- Navigation: rendered from the registry in lib/navigation.ts.
                 Gates live beside each entry there, so a link cannot appear
                 without them. -->
            <nav class="flex-1 space-y-1 p-2">
                <template v-for="item in visibleNav" :key="item.route">
                    <p
                        v-if="item.section && !collapsed"
                        class="px-3 mb-2 mt-4 text-xs font-semibold uppercase tracking-wider text-muted-foreground"
                    >
                        {{ __(item.section) }}
                    </p>

                    <Link
                        :href="route(item.route)"
                        :class="[
                            'flex items-center rounded-lg text-sm font-medium transition-colors',
                            collapsed ? 'justify-center p-3' : 'gap-3 px-3 py-2',
                            isCurrent(item)
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:bg-accent hover:text-accent-foreground',
                        ]"
                    >
                        <component :is="item.icon" class="h-5 w-5 shrink-0" />
                        <span v-if="!collapsed">{{ __(item.label) }}</span>
                    </Link>
                </template>
            </nav>

            <!-- Footer -->
            <div class="border-t border-border p-2">
                <StatusPickerDropdown
                    :avatar-url="auth.user.avatar"
                    :user-name="auth.user.name"
                    :initial-status="userStatus"
                    :compact="collapsed"
                />
            </div>
        </aside>

        <!-- Main Content -->
        <ChatBubble v-if="activeFeatures?.includes('ai')" />

        <main id="main-content" tabindex="-1" :class="['flex-1 transition-all duration-300 flex flex-col', collapsed ? 'lg:ml-16' : 'lg:ml-64']">
            <!-- Impersonate Banner -->
            <ImpersonateBanner
                v-if="impersonating?.is_impersonating"
                :user-name="auth.user.name"
            />
            <!-- Header -->
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between gap-3 border-b border-border bg-background/80 backdrop-blur-sm px-4 sm:px-6">
                <Sheet v-model:open="mobileOpen">
                    <SheetTrigger as-child>
                        <Button variant="ghost" size="icon" class="lg:hidden" :aria-label="__('Menu')">
                            <Menu class="h-5 w-5" />
                        </Button>
                    </SheetTrigger>
                    <SheetContent side="left" class="w-72 p-0">
                        <SheetHeader class="border-b border-border px-4 py-4 text-left">
                            <SheetTitle>{{ __('Menu') }}</SheetTitle>
                        </SheetHeader>
                        <nav class="flex-1 space-y-1 overflow-y-auto p-2">
                            <template v-for="item in visibleNav" :key="item.route">
                                <p
                                    v-if="item.section"
                                    class="px-3 mb-2 mt-4 text-xs font-semibold uppercase tracking-wider text-muted-foreground"
                                >
                                    {{ __(item.section) }}
                                </p>
                                <Link
                                    :href="route(item.route)"
                                    class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors"
                                    :class="
                                        isCurrent(item)
                                            ? 'bg-primary text-primary-foreground'
                                            : 'text-muted-foreground hover:bg-accent hover:text-accent-foreground'
                                    "
                                    @click="mobileOpen = false"
                                >
                                    <component :is="item.icon" class="h-5 w-5 shrink-0" />
                                    <span>{{ __(item.label) }}</span>
                                </Link>
                            </template>
                        </nav>
                    </SheetContent>
                </Sheet>
                <div class="min-w-0 flex-1">
                    <slot name="header" />
                </div>
                <div class="flex shrink-0 items-center gap-1 sm:gap-2">
                    <NotificationCenter />
                    <LanguageSwitcher />
                    <Button variant="ghost" size="icon" :aria-label="__('Toggle theme')" @click="toggleDark">
                        <Sun v-if="isDark" class="h-5 w-5" />
                        <Moon v-else class="h-5 w-5" />
                    </Button>
                    <Link :href="route('logout')" method="post" as="button">
                        <Button variant="ghost" size="sm" class="gap-2">
                            <LogOut class="h-4 w-4" />
                            {{ __('Sign out') }}
                        </Button>
                    </Link>
                </div>
            </header>

            <!-- Page Content -->
            <div class="p-6">
                <slot />
            </div>
        </main>
    </div>
</template>
