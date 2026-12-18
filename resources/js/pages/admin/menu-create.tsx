import { Head } from '@inertiajs/react';
import DishForm from '@/components/admin/dish-form';
import type { AdminCategory } from '@/components/admin/types';

type Props = {
    categories: AdminCategory[];
};

/**
 * The "Add dish" page: the shared dish form in create mode, posting to
 * POST /admin/menu. The dish starts active and not featured.
 */
export default function AdminMenuCreate({ categories }: Props) {
    return (
        <>
            <Head title="Add dish">
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="grid gap-6 bg-slate-50 px-4 py-6 dark:bg-slate-950 md:px-6 lg:px-8">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                        Add dish
                    </h1>
                    <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                        New dishes land on the menu as active. Uncheck
                        &ldquo;Active&rdquo; before saving to keep it hidden
                        from the storefronts.
                    </p>
                </div>

                <DishForm categories={categories} dish={null} />
            </div>
        </>
    );
}
