import { Head } from '@inertiajs/react';
import PromotionForm from '@/components/admin/promotion-form';

/**
 * The "Add promotion" page: the shared promotion form in create mode,
 * posting to POST /admin/promotions. The promotion starts active.
 */
export default function AdminPromotionCreate() {
    return (
        <>
            <Head title="Add promotion">
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="grid gap-6 bg-slate-50 px-4 py-6 dark:bg-slate-950 md:px-6 lg:px-8">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                        Add promotion
                    </h1>
                    <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                        New promotions show on every storefront while they
                        are active and inside their window.
                    </p>
                </div>

                <PromotionForm promotion={null} />
            </div>
        </>
    );
}
