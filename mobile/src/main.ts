import { createApp } from 'vue';
import App from '@/app/App.vue';
import { router } from '@/app/router';
import { onUnauthorized } from '@/lib/api';
import { __ } from '@/lib/i18n';
import '@/style.css';

const app = createApp(App);

onUnauthorized(() => router.push({ name: 'login' }));
app.config.globalProperties.__ = __;
app.use(router).mount('#app');
