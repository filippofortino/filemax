import { createInertiaApp, router, usePage } from '@inertiajs/react';
import { useEffect, type ReactNode } from 'react';
import { toast, Toaster } from '@/components/ui/toast';
import { setLocale, t } from '@/lib/i18n';
import type { SharedProps } from '@/lib/types';
import '../css/app.css';

router.on('flash', ({ detail }) => {
    if (detail.flash.toast) {
        toast.add(detail.flash.toast);
    }
});

router.on('networkError', () => {
    toast.add({
        id: 'network-error',
        type: 'error',
        title: t('Connection lost'),
        description: t('Check your connection and try again.'),
        timeout: 0,
        priority: 'high',
    });
    return false;
});

/** Around every page: sets the language before the page renders, so t() speaks it on the server and in the browser. */
function Localized({ children }: { children: ReactNode }) {
    const { locale, translations } = usePage<SharedProps>().props;
    setLocale(locale, translations);
    useEffect(() => {
        document.documentElement.lang = locale;
    }, [locale]);
    return children;
}

void createInertiaApp({
    title: (title) => (title ? `${title} · Filemax` : 'Filemax'),
    pages: {
        path: './pages',
        extension: '.tsx',
    },
    progress: {
        color: '#2140E0',
    },
    layout: () => Localized,
    strictMode: true,
    withApp: (app) => <Toaster>{app}</Toaster>,
});
