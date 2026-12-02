import type { RouteRecordRaw } from 'vue-router';
import DashboardPage from './pages/DashboardPage.vue';
import LoginPage from './pages/LoginPage.vue';
import RegisterPage from './pages/RegisterPage.vue';

// `meta.auth` is what the shell's guard reads; the route named `login` is where
// it sends a visitor without a token.
const routes: RouteRecordRaw[] = [
    { path: '/', name: 'dashboard', component: DashboardPage, meta: { auth: true } },
    { path: '/login', name: 'login', component: LoginPage },
    { path: '/register', name: 'register', component: RegisterPage },
];

export default routes;
