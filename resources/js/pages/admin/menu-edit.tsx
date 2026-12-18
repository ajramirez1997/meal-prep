import { Head } from '@inertiajs/react';
import DishForm from '@/components/admin/dish-form';
import type { AdminCategory, AdminDish } from '@/components/admin/types';

type Props = {
    dish: AdminDish;
    categories: AdminCategory[];
};

/**
 * The edit page for one dish: the shared dish form in edit mode (PUT
 * /admin/menu/{dish}), with the deactivation/replacement flow and the
 * archive-vs-delete danger zone driven by the dish's history flags.
 */
export default function AdminMenuEdit({ dish, categories }: Props) {
    return (
        <>
            <Head title={`Edit ${dish.name}`}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="grid gap-6 bg-slate-50 px-4 py-6 dark:bg-slate-950 md:px-6 lg:px-8">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                        Edit dish
                    </h1>
                    <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                        {dish.name}
                        {dish.category !== null && ` · ${dish.category}`}
                        {dish.archived_at !== null && ' · archived'}
                    </p>
                </div>

                <DishForm categories={categories} dish={dish} />
            </div>
        </>
    );
}
