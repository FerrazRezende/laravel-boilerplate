import { getToken } from '@/lib/token';
import { createRouter, createWebHashHistory, type RouteRecordRaw } from 'vue-router';

// A module joins the app by shipping Modules/<Name>/mobile/routes.ts; nothing
// here names a module. Hash history because a packaged shell has no server to
// answer deep links.
const slices = import.meta.glob<{ default: RouteRecordRaw[] }>('@modules/*/mobile/routes.ts', { eager: true });

export const router = createRouter({
    history: createWebHashHistory(),
    routes: Object.values(slices).flatMap((slice) => slice.default),
});

router.beforeEach((to) => (to.meta.auth && !getToken() ? { name: 'login' } : true));
