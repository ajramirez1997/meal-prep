import type { Auth } from '@/types/auth';
import type { Site } from '@/types/site';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            appUrl: string;
            auth: Auth;
            sidebarOpen: boolean;
            site: Site | null;
            /** Every storefront keyed by its config key, for ?site= theming. */
            sites: Record<string, Site>;
            /** The Messenger relay chat widget renders only when enabled. */
            chatEnabled: boolean;
            /** Single-business social links for the footer. */
            socials: { facebook: string | null; messenger: string | null };
            [key: string]: unknown;
        };
    }
}
