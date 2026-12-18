import { Head } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { useEffect, useRef } from 'react';

type SheetRow = {
    name: string;
    quantity: number;
};

type DeliveryRow = {
    order_number: string;
    meal_label: string;
    customer: string;
    phone: string;
    address: string;
    landmark: string | null;
    delivery_window: string | null;
    notes: string | null;
    items: SheetRow[];
};

type DeliverySheet = {
    date: string;
    date_label: string;
    generated_at_label: string;
    rows: DeliveryRow[];
};

type Props = {
    sheet: DeliverySheet;
};

/**
 * Auto-prints the sheet once on mount. The ref guard keeps React
 * StrictMode's double effect invocation in dev from printing twice.
 */
function useAutoPrint(): void {
    const printed = useRef(false);

    useEffect(() => {
        if (printed.current) {
            return;
        }

        printed.current = true;

        window.print();
    }, []);
}

/**
 * Printable delivery sheet: one row per delivery on the chosen date with
 * the customer, full address, phone, landmark, delivery window, items and
 * a blank signature line for the courier. Renders standalone (no admin
 * chrome) via the app.tsx 'admin/print/' layout branch.
 */
export default function AdminDeliverySheet({ sheet }: Props) {
    useAutoPrint();

    return (
        <div className="min-h-screen bg-white text-black">
            <Head title={`Delivery sheet · ${sheet.date}`}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="mx-auto w-full max-w-3xl px-5 py-6 print:px-0 print:py-0">
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-bold">Delivery sheet</h1>
                        <p className="mt-0.5 text-sm text-neutral-600">{sheet.date_label}</p>
                    </div>
                    <div className="flex items-center gap-2 print:hidden">
                        <a
                            href="/admin/orders"
                            className="inline-flex min-h-11 items-center gap-1.5 rounded-lg border border-neutral-300 px-3 text-sm font-medium"
                        >
                            <ArrowLeft className="size-4" aria-hidden="true" />
                            Orders
                        </a>
                        <button
                            type="button"
                            onClick={() => window.print()}
                            className="inline-flex min-h-11 items-center gap-1.5 rounded-lg bg-neutral-900 px-3 text-sm font-semibold text-white"
                        >
                            <Printer className="size-4" aria-hidden="true" />
                            Print
                        </button>
                    </div>
                </div>

                {sheet.rows.length === 0 ? (
                    <p className="mt-8 text-sm text-neutral-600">
                        No deliveries scheduled for this date.
                    </p>
                ) : (
                    <ul className="mt-6 flex flex-col gap-5">
                        {sheet.rows.map((row, index) => (
                            <li
                                key={`${row.order_number}-${index}`}
                                className="break-inside-avoid border border-neutral-300 p-4"
                            >
                                <div className="flex items-start justify-between gap-4">
                                    <div>
                                        <h2 className="text-base font-bold">{row.customer}</h2>
                                        <p className="font-mono text-xs text-neutral-600">
                                            {row.order_number} · {row.meal_label}
                                        </p>
                                    </div>
                                    <p className="text-sm text-neutral-700 tabular-nums">
                                        {row.phone}
                                    </p>
                                </div>

                                <p className="mt-2 text-sm">{row.address}</p>
                                {row.landmark ? (
                                    <p className="text-sm text-neutral-600">
                                        Landmark: {row.landmark}
                                    </p>
                                ) : null}
                                {row.delivery_window ? (
                                    <p className="text-sm text-neutral-600">
                                        Window: {row.delivery_window}
                                    </p>
                                ) : null}
                                {row.notes ? (
                                    <p className="text-sm text-neutral-600">Note: {row.notes}</p>
                                ) : null}

                                <ul className="mt-2 border-t border-neutral-200 pt-2 text-sm">
                                    {row.items.map((item) => (
                                        <li key={item.name} className="flex justify-between">
                                            <span>{item.name}</span>
                                            <span className="tabular-nums">× {item.quantity}</span>
                                        </li>
                                    ))}
                                </ul>

                                <div className="mt-5 flex items-end justify-between">
                                    <div className="w-56">
                                        <p className="text-[10px] tracking-wide text-neutral-500 uppercase">
                                            Received by / signature
                                        </p>
                                        <div className="mt-6 border-b border-neutral-800" />
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                <p className="mt-8 text-xs text-neutral-500">
                    Generated {sheet.generated_at_label}
                </p>
            </div>
        </div>
    );
}
