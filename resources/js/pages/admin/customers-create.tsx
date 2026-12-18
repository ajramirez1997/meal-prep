import { Head, Link } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import CustomerForm from '@/components/admin/customer-form';
import type { DeliveryAreaOption } from '@/components/admin/customer-types';

type Props = {
    /** Every active delivery area (shared across storefronts), sorted. */
    areas: DeliveryAreaOption[];
    /** The configured delivery window options from settings. */
    deliveryWindows: string[];
};

/**
 * The "Add customer" page: a new customer-role account with a verified
 * email (admin-created accounts are trusted), ready to take orders.
 */
export default function AdminCustomersCreate({ areas, deliveryWindows }: Props) {
    return (
        <>
            <Head title="Add customer">
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="grid gap-6 bg-slate-50 px-4 py-6 dark:bg-slate-950 md:px-6 lg:px-8">
                <div>
                    <Link
                        href="/admin/customers"
                        className="inline-flex min-h-11 items-center gap-1.5 text-sm font-medium text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300"
                    >
                        <ChevronLeft className="size-4" aria-hidden="true" />
                        Back to customers
                    </Link>
                    <h1 className="mt-2 text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                        Add customer
                    </h1>
                    <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                        For walk-ins and messenger orders: the account starts
                        verified so they can order right away.
                    </p>
                </div>

                <div className="max-w-xl">
                    <CustomerForm
                        action="/admin/customers"
                        method="post"
                        customer={null}
                        areas={areas}
                        deliveryWindows={deliveryWindows}
                        passwordRequired
                        submitLabel="Add customer"
                    />
                </div>
            </div>
        </>
    );
}
