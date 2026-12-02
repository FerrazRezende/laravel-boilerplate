/// <reference types="vite/client" />

import 'vue';

declare module 'vue' {
    interface ComponentCustomProperties {
        __: (key: string, replace?: Record<string, string | number>) => string;
    }
}

declare module '*.vue' {
    import type { DefineComponent } from 'vue';

    const component: DefineComponent;
    export default component;
}

declare module 'vue-router' {
    interface RouteMeta {
        auth?: boolean;
    }
}
