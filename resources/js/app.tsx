import { createInertiaApp } from '@inertiajs/react';
import { PrimeReactProvider } from 'primereact/api';
import type { ComponentType } from 'react';
import { createRoot } from 'react-dom/client';

import '@fontsource-variable/montserrat';
import 'primereact/resources/themes/lara-light-teal/theme.css';
import 'primeicons/primeicons.css';
import '../css/app.css';

const pages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx');

createInertiaApp({
    resolve: async (name) => {
        const loader = pages[`./pages/${name}.tsx`];

        if (!loader) {
            throw new Error(`Page introuvable : ${name}`);
        }

        return (await loader()).default;
    },
    progress: { color: 'var(--o500)' },
    setup({ el, App, props }) {
        createRoot(el).render(
            <PrimeReactProvider>
                <App {...props} />
            </PrimeReactProvider>,
        );
    },
});
