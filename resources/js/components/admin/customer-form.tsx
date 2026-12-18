import { Form } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import InputError from '@/components/input-error';
import type { DeliveryAreaOption } from '@/components/admin/customer-types';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * Native select styled like the form's text inputs: at least 44px tall
 * with a static chevron, so pickers stay native on phones.
 */
const SELECT_CLASS =
    'h-11 w-full appearance-none rounded-md border border-input bg-transparent px-3 pr-10 text-base shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm';

type CustomerFormProps = {
    /** POST /admin/customers (create) or PUT /admin/customers/{id} (edit). */
    action: string;
    method: 'post' | 'put';
    /** Prefill for the edit form; null on create. */
    customer: {
        name: string;
        email: string;
        phone: string;
        address: string;
        landmark: string;
        allergies: string;
        delivery_area_id: number | null;
        delivery_window: string;
    } | null;
    /** Every active delivery area (shared across storefronts), sorted. */
    areas: DeliveryAreaOption[];
    /** The configured delivery window options from settings. */
    deliveryWindows: string[];
    /** Whether the password fields are required (create) or optional (edit). */
    passwordRequired: boolean;
    submitLabel: string;
};

/**
 * The shared customer create/edit form for the admin Customer List.
 * Plain string actions keep the form independent of generated wayfinder
 * shapes, like every other admin form.
 */
export default function CustomerForm({
    action,
    method,
    customer,
    areas,
    deliveryWindows,
    passwordRequired,
    submitLabel,
}: CustomerFormProps) {
    return (
        <Form
            action={action}
            method={method}
            options={{ preserveScroll: true }}
            resetOnSuccess={!passwordRequired}
            className="grid gap-6"
        >
            {({ processing, errors }) => (
                <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900">
                    <div className="grid gap-4">
                        <div className="grid gap-1.5">
                            <Label htmlFor="customer-name">Name</Label>
                            <Input
                                id="customer-name"
                                name="name"
                                type="text"
                                required
                                maxLength={120}
                                autoComplete="name"
                                placeholder="Full name"
                                defaultValue={customer?.name ?? ''}
                                className="h-11"
                            />
                            <InputError message={errors.name} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="customer-email">Email address</Label>
                            <Input
                                id="customer-email"
                                name="email"
                                type="email"
                                required
                                maxLength={255}
                                autoComplete="email"
                                placeholder="Email address"
                                defaultValue={customer?.email ?? ''}
                                className="h-11"
                            />
                            <InputError message={errors.email} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="customer-phone">
                                Phone <span className="font-normal text-slate-500 dark:text-slate-400">(optional)</span>
                            </Label>
                            <Input
                                id="customer-phone"
                                name="phone"
                                type="tel"
                                maxLength={32}
                                autoComplete="tel"
                                placeholder="+63 9## ### ####"
                                defaultValue={customer?.phone ?? ''}
                                className="h-11"
                            />
                            <InputError message={errors.phone} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="customer-address">
                                Delivery address <span className="font-normal text-slate-500 dark:text-slate-400">(optional)</span>
                            </Label>
                            <Input
                                id="customer-address"
                                name="address"
                                type="text"
                                maxLength={500}
                                autoComplete="street-address"
                                placeholder="House / street / barangay, city"
                                defaultValue={customer?.address ?? ''}
                                className="h-11"
                            />
                            <InputError message={errors.address} />
                        </div>

                        <div className="mt-2 border-t border-slate-200 pt-5 dark:border-slate-800">
                            <h2 className="text-sm font-semibold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                Delivery details
                            </h2>
                            <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                                Saved on the customer and prefilled when you
                                place an order for them.
                            </p>
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="customer-landmark">
                                Landmark{' '}
                                <span className="font-normal text-slate-500 dark:text-slate-400">(optional)</span>
                            </Label>
                            <Input
                                id="customer-landmark"
                                name="landmark"
                                type="text"
                                maxLength={255}
                                placeholder="e.g. Beside the blue gate"
                                defaultValue={customer?.landmark ?? ''}
                                className="h-11"
                            />
                            <InputError message={errors.landmark} />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="customer-delivery-area">
                                    Delivery area{' '}
                                    <span className="font-normal text-slate-500 dark:text-slate-400">(optional)</span>
                                </Label>
                                <div className="relative">
                                    <select
                                        id="customer-delivery-area"
                                        name="delivery_area_id"
                                        defaultValue={
                                            customer?.delivery_area_id == null
                                                ? ''
                                                : String(customer.delivery_area_id)
                                        }
                                        className={SELECT_CLASS}
                                    >
                                        <option value="">No saved area</option>
                                        {areas.map((area) => (
                                            <option key={area.id} value={area.id}>
                                                {area.name}
                                                {area.province !== null
                                                    ? `, ${area.province}`
                                                    : ''}
                                                {` — ${area.fee_label}`}
                                            </option>
                                        ))}
                                    </select>
                                    <ChevronDown
                                        className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-slate-400 dark:text-slate-500"
                                        aria-hidden="true"
                                    />
                                </div>
                                <InputError message={errors.delivery_area_id} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="customer-delivery-window">
                                    Delivery window{' '}
                                    <span className="font-normal text-slate-500 dark:text-slate-400">(optional)</span>
                                </Label>
                                <div className="relative">
                                    <select
                                        id="customer-delivery-window"
                                        name="delivery_window"
                                        defaultValue={customer?.delivery_window ?? ''}
                                        className={SELECT_CLASS}
                                    >
                                        <option value="">Any time</option>
                                        {deliveryWindows.map((window) => (
                                            <option key={window} value={window}>
                                                {window}
                                            </option>
                                        ))}
                                    </select>
                                    <ChevronDown
                                        className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-slate-400 dark:text-slate-500"
                                        aria-hidden="true"
                                    />
                                </div>
                                <InputError message={errors.delivery_window} />
                            </div>
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="customer-allergies">
                                Allergies{' '}
                                <span className="font-normal text-slate-500 dark:text-slate-400">(optional)</span>
                            </Label>
                            <Input
                                id="customer-allergies"
                                name="allergies"
                                type="text"
                                maxLength={255}
                                placeholder="e.g. peanuts, shellfish"
                                defaultValue={customer?.allergies ?? ''}
                                className="h-11"
                            />
                            <InputError message={errors.allergies} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="customer-password">
                                {passwordRequired ? (
                                    'Password'
                                ) : (
                                    <>
                                        New password{' '}
                                        <span className="font-normal text-slate-500 dark:text-slate-400">
                                            (leave blank to keep the current one)
                                        </span>
                                    </>
                                )}
                            </Label>
                            <Input
                                id="customer-password"
                                name="password"
                                type="password"
                                required={passwordRequired}
                                autoComplete="new-password"
                                className="h-11"
                            />
                            <InputError message={errors.password} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="customer-password-confirmation">
                                Confirm password
                            </Label>
                            <Input
                                id="customer-password-confirmation"
                                name="password_confirmation"
                                type="password"
                                autoComplete="new-password"
                                className="h-11"
                            />
                            <InputError message={errors.password_confirmation} />
                        </div>
                    </div>

                    <Button
                        disabled={processing}
                        data-test="save-customer-button"
                        className="mt-6 h-11 rounded-full bg-slate-900 px-6 text-white hover:bg-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700"
                    >
                        {submitLabel}
                    </Button>
                </section>
            )}
        </Form>
    );
}
