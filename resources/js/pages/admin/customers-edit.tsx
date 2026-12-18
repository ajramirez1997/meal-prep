import { Head, Link } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import CustomerForm from '@/components/admin/customer-form';
import type {
    CustomerRow,
    DeliveryAreaOption,
} from '@/components/admin/customer-types';

type Props = {
    customer: CustomerRow;
    /** Every active delivery area (shared across storefronts), sorted. */
    areas: DeliveryAreaOption[];
    /** The configured delivery window options from settings. */
    deliveryWindows: string[];
};

/**
 * The "Edit customer" page: profile details with an optional password
 * reset (blank keeps the current password).
 */
export default function AdminCustomersEdit({
    customer,
    areas,
    deliveryWindows,
}: Props) {
    return (
        <>
            <Head title={`Edit ${customer.name}`}>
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
                        Edit customer
                    </h1>
                    <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                        {customer.orders_count}{' '}
                        {customer.orders_count === 1 ? 'order' : 'orders'} on
                        file · block or unblock from the customer list.
                    </p>
                </div>

                <div className="max-w-xl">
                    <CustomerForm
                        action={`/admin/customers/${customer.id}`}
                        method="put"
                        customer={{
                            name: customer.name,
                            email: customer.email,
                            phone: customer.phone,
                            address: customer.address,
                            landmark: customer.landmark,
                            allergies: customer.allergies,
                            delivery_area_id: customer.delivery_area_id,
                            delivery_window: customer.delivery_window,
                        }}
                        areas={areas}
                        deliveryWindows={deliveryWindows}
                        passwordRequired={false}
                        submitLabel="Save changes"
                    />
                </div>
            </div>
        </>
    );
}
