import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import Home from '@host/pages/Home';

void createInertiaApp({
    resolve: (name) => {
        if (name !== 'Home') {
            throw new Error(`Unknown host page: ${name}`);
        }

        return Home;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
