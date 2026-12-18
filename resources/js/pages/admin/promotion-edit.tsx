import { Head } from '@inertiajs/react';
import PromotionForm from '@/components/admin/promotion-form';
import type { AdminPromotion } from '@/components/admin/promotion-types';

type Props = {
    promotion: AdminPromotion;
};

/**
 * The edit page for one promotion: the shared promotion form in edit mode
 * (PUT /admin/promotions/{promotion}), with the live storefront preview.
 */
export default function AdminPromotionEdit({ promotion }: Props) {
    return (
        <>
            <Head title={`Edit ${promotion.title}`}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="grid gap-6 bg-slate-50 px-4 py-6 dark:bg-slate-950 md:px-6 lg:px-8">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                        Edit promotion
                    </h1>
                    <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                        {promotion.starts_at_formatted} →{' '}
                        {promotion.ends_at_formatted}
                    </p>
                </div>

                <PromotionForm promotion={promotion} />
            </div>
        </>
    );
}
