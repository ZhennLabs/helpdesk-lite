import '../css/app.css';
import './bootstrap';
import './echo';
import { createRoot } from 'react-dom/client';
import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { Toaster, toast } from 'sonner';
import ErrorBoundary from './Components/ErrorBoundary';

const appName = import.meta.env.VITE_APP_NAME || 'Helpdesk Lite';

router.on('before', (event) => {
    const token = typeof document !== 'undefined'
        ? document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        : null;
    if (token) {
        event.detail.visit.headers = {
            ...event.detail.visit.headers,
            'X-CSRF-TOKEN': token,
        };
    }
});

router.on('invalid', (event) => {
    const status = event.detail.response?.status;
    if (status === 419) {
        event.preventDefault();
        toast.warning('Sesi halaman kedaluwarsa, memuat ulang...');
        window.location.reload();
    } else if (status === 429) {
        event.preventDefault();
        toast.error('Terlalu banyak percobaan. Silakan tunggu sebentar dan coba lagi.');
    } else if (status === 403) {
        event.preventDefault();
        toast.error('Anda tidak memiliki izin untuk melakukan tindakan ini.');
    } else if (status === 404) {
        event.preventDefault();
        toast.error('Data atau halaman yang diminta tidak ditemukan.');
    } else if (status >= 500) {
        event.preventDefault();
        toast.error('Terjadi gangguan pada server. Silakan coba lagi beberapa saat.');
    }
});

router.on('error', (event) => {
    const errs = event.detail.errors || {};
    const firstMsg = Object.values(errs)[0];
    if (firstMsg && typeof window !== 'undefined' && window.location.pathname !== '/login') {
        toast.error(String(firstMsg));
    }
});

router.on('exception', () => {
    toast.error('Koneksi ke server terputus. Periksa jaringan Anda dan coba lagi.');
});

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./Pages/${name}.jsx`, import.meta.glob('./Pages/**/*.jsx')),
    setup({ el, App, props }) {
        const root = createRoot(el);
        root.render(
            <ErrorBoundary>
                <App {...props} />
                <Toaster position="top-right" richColors closeButton />
            </ErrorBoundary>
        );
    },
    progress: {
        color: '#059669',
    },
});
