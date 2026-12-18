import { Head } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { useEffect, useRef } from 'react';

type SheetRow = {
    name: string;
    quantity: number;
};

type KitchenGroup = {
    meal: string;
    meal_label: string;
    deliveries: number;
    rows: SheetRow[];
};

type KitchenSheet = {
    date: string;
    date_label: string;
    generated_at_label: string;
    groups: KitchenGroup[];
};

type Props = {
    sheet: KitchenSheet;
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
 * Printable kitchen sheet: every delivery on the chosen date grouped by
 * meal slot, with dish names and aggregated quantities. Renders standalone
 * (no admin chrome) via the app.tsx 'admin/print/' layout branch.
 */
export default function AdminKitchenSheet({ sheet }: Props) {
    useAutoPrint();

    return (
        <div className="min-h-screen bg-white text-black">
            <Head title={`Kitchen sheet · ${sheet.date}`}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="mx-auto w-full max-w-3xl px-5 py-6 print:px-0 print:py-0">
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-bold">Kitchen sheet</h1>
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

                {sheet.groups.length === 0 ? (
                    <p className="mt-8 text-sm text-neutral-600">
                        No deliveries scheduled for this date.
                    </p>
                ) : (
                    <div className="mt-6 flex flex-col gap-6">
                        {sheet.groups.map((group) => (
                            <section key={group.meal}>
                                <h2 className="border-b border-black pb-1 text-base font-bold uppercase">
                                    {group.meal_label}
                                    <span className="float-right text-sm font-normal normal-case">
                                        {group.deliveries}{' '}
                                        {group.deliveries === 1 ? 'delivery' : 'deliveries'}
                                    </span>
                                </h2>
                                <table className="mt-2 w-full text-left text-sm">
                                    <thead>
                                        <tr className="border-b border-neutral-300 text-xs uppercase">
                                            <th scope="col" className="py-1.5 pr-3 font-semibold">
                                                Dish
                                            </th>
                                            <th scope="col" className="py-1.5 font-semibold">
                                                Quantity
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {group.rows.map((row) => (
                                            <tr key={row.name} className="border-b border-neutral-200">
                                                <td className="py-1.5 pr-3">{row.name}</td>
                                                <td className="py-1.5 tabular-nums">{row.quantity}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </section>
                        ))}
                    </div>
                )}

                <p className="mt-8 text-xs text-neutral-500">
                    Generated {sheet.generated_at_label}
                </p>
            </div>
        </div>
    );
}
