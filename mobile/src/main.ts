import { VueQueryPlugin } from '@tanstack/vue-query';
import { createApp } from 'vue';
import App from '@/app/App.vue';
import { router } from '@/app/router';
import { onUnauthorized } from '@/lib/api';
import { __ } from '@/lib/i18n';
import { clearCache, persistCache, queryClient } from '@/lib/query';
import '@/style.css';

// Restored before the first render, so an offline start already has the last snapshot.
await persistCache();

const app = createApp(App);

onUnauthorized(async () => {
    await clearCache();
    await router.push({ name: 'login' });
});
app.config.globalProperties.__ = __;
app.use(VueQueryPlugin, { queryClient }).use(router).mount('#app');
