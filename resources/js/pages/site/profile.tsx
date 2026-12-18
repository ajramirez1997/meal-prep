import { Form } from '@inertiajs/react';
import { CheckCircle2, ChevronDown } from 'lucide-react';
import InputError from '@/components/input-error';
import SiteHead from '@/components/public/site-head';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useSite } from '@/hooks/use-site';
import { isDarkColor } from '@/lib/site-style';

/** Error text partner shade for dark storefronts (see app.css site-dark). */
const FIELD_ERROR_CLASS = 'site-dark:text-red-400';

type ProfileArea = {
    id: number;
    name: string;
    province: string | null;
    fee_label: string;
};

type Props = {
    /** The signed-in user's profile details as served by the controller. */
    user: {
        name: string;
        phone: string | null;
        address: string | null;
        landmark: string | null;
        allergies: string | null;
        delivery_area_id: number | null;
        delivery_window: string | null;
    };
    /** Every active delivery area (shared across storefronts), sorted. */
    areas: ProfileArea[];
    /** The storefront's configured delivery windows. */
    deliveryWindows: string[];
    /** True after the profile details card saved (redirected ?saved=1). */
    saved: boolean;
    /** True after the password card saved (redirected ?password-saved=1). */
    passwordSaved: boolean;
};

/**
 * Native select with the same treatment as the text inputs: at least 44px
 * tall, site-themed, with a static chevron. Native pickers keep the best
 * mobile experience (spec: correct keyboards / pickers on phones).
 */
const PROFILE_SELECT_CLASS =
    'h-11 w-full appearance-none rounded-md border border-input bg-transparent px-3 pr-10 text-base shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-base';

/** Green confirmation banner shown after a card saves, mirroring the contact form. */
function SavedNotice({ title, body }: { title: string; body: string }) {
    return (
        <div
            role="status"
            className="mb-6 flex items-start gap-3 rounded-xl border border-green-200 bg-green-50 p-4"
        >
            <CheckCircle2
                className="mt-0.5 size-5 shrink-0 text-green-600"
                aria-hidden="true"
            />
            <div>
                <p className="text-sm font-bold text-green-800">{title}</p>
                <p className="mt-0.5 text-sm leading-relaxed text-green-700">
                    {body}
                </p>
            </div>
        </div>
    );
}

/**
 * The shared storefront profile page, themed by the site prop like every
 * other pages/site/* page. Two independent cards: the customer's profile
 * details (name, phone, address, landmark, delivery area, delivery window,
 * allergies) and the password change, each posting to the current site's
 * prefixed routes with Inertia <Form>. Deliberately no email editing —
 * that stays in the admin shell's settings area, where a change
 * re-triggers verification.
 */
export default function SiteProfile({
    user,
    areas,
    deliveryWindows,
    saved,
    passwordSaved,
}: Props) {
    const site = useSite();

    return (
        <>
            <SiteHead
                title={`My Profile · ${site.name}`}
                description={`Update your ${site.name} profile details and password.`}
                canonicalPath={`/${site.path}/profile`}
            />

            <div
                data-site-dark={isDarkColor(site.palette.bg) ? 'true' : undefined}
                className="mx-auto w-full max-w-2xl px-4 py-10 md:px-6 md:py-14"
            >
                <h1 className="font-site-display text-2xl font-bold text-site-text md:text-3xl">
                    My Profile
                </h1>
                <p className="mt-1 text-sm text-site-muted">
                    Your {site.name} account details, saved for every order.
                </p>

                <div className="mt-6 grid gap-4 md:gap-6">
                    {/* Profile details: name, phone and the full delivery
                        details (address, landmark, area, window, allergies)
                        the ordering wizard prefills from. */}
                    <section
                        aria-labelledby="profile-details-heading"
                        className="rounded-2xl bg-site-surface p-4 shadow-sm md:p-5"
                    >
                        <h2
                            id="profile-details-heading"
                            className="font-site-display text-xl font-bold text-site-text md:text-2xl"
                        >
                            Profile details
                        </h2>
                        <p className="mt-1 text-sm leading-relaxed text-site-muted">
                            We use these to deliver your orders.
                        </p>

                        {saved && (
                            <div className="mt-4">
                                <SavedNotice
                                    title="Profile saved!"
                                    body="Your details have been updated."
                                />
                            </div>
                        )}

                        {/* Site routes are unnamed and prefixed, so build the
                            action from the resolved site: posting from /onyx
                            hits /onyx/profile. */}
                        <Form
                            action={`/${site.path}/profile`}
                            method="post"
                            options={{ preserveScroll: true }}
                            className="mt-4 grid gap-3.5"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="profile-name">
                                            Name
                                        </Label>
                                        {/* text-base at every breakpoint:
                                            iOS zooms inputs under 16px. */}
                                        <Input
                                            id="profile-name"
                                            name="name"
                                            type="text"
                                            required
                                            maxLength={120}
                                            defaultValue={user.name}
                                            autoComplete="name"
                                            placeholder="Juan Dela Cruz"
                                            className="h-11 text-base md:text-base"
                                        />
                                        <InputError
                                            message={errors.name}
                                            className={FIELD_ERROR_CLASS}
                                        />
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="profile-phone">
                                            Phone{' '}
                                            <span className="font-normal text-site-muted">
                                                (optional)
                                            </span>
                                        </Label>
                                        <Input
                                            id="profile-phone"
                                            name="phone"
                                            type="tel"
                                            maxLength={32}
                                            defaultValue={user.phone ?? ''}
                                            autoComplete="tel"
                                            inputMode="tel"
                                            placeholder="+63 917 000 0000"
                                            className="h-11 text-base md:text-base"
                                        />
                                        <InputError
                                            message={errors.phone}
                                            className={FIELD_ERROR_CLASS}
                                        />
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="profile-address">
                                            Delivery address{' '}
                                            <span className="font-normal text-site-muted">
                                                (optional)
                                            </span>
                                        </Label>
                                        <textarea
                                            id="profile-address"
                                            name="address"
                                            rows={3}
                                            maxLength={500}
                                            defaultValue={user.address ?? ''}
                                            autoComplete="street-address"
                                            placeholder="House no. and street, barangay, city, province"
                                            className="border-input placeholder:text-muted-foreground flex w-full rounded-md border bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none md:text-base"
                                        />
                                        <InputError
                                            message={errors.address}
                                            className={FIELD_ERROR_CLASS}
                                        />
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="profile-landmark">
                                            Landmark{' '}
                                            <span className="font-normal text-site-muted">
                                                (optional)
                                            </span>
                                        </Label>
                                        <Input
                                            id="profile-landmark"
                                            name="landmark"
                                            type="text"
                                            maxLength={255}
                                            defaultValue={user.landmark ?? ''}
                                            placeholder="Blue gate across the chapel"
                                            className="h-11 text-base md:text-base"
                                        />
                                        <InputError
                                            message={errors.landmark}
                                            className={FIELD_ERROR_CLASS}
                                        />
                                    </div>

                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div className="grid gap-1.5">
                                            <Label htmlFor="profile-area">
                                                Delivery area{' '}
                                                <span className="font-normal text-site-muted">
                                                    (optional)
                                                </span>
                                            </Label>
                                            <div className="relative">
                                                <select
                                                    id="profile-area"
                                                    name="delivery_area_id"
                                                    defaultValue={
                                                        user.delivery_area_id ===
                                                        null
                                                            ? ''
                                                            : String(
                                                                  user.delivery_area_id,
                                                              )
                                                    }
                                                    className={
                                                        PROFILE_SELECT_CLASS
                                                    }
                                                >
                                                    <option value="">
                                                        Not set
                                                    </option>
                                                    {areas.map((area) => (
                                                        <option
                                                            key={area.id}
                                                            value={area.id}
                                                        >
                                                            {area.name}
                                                            {area.province !==
                                                            null
                                                                ? `, ${area.province}`
                                                                : ''}
                                                            {` — ${area.fee_label}`}
                                                        </option>
                                                    ))}
                                                </select>
                                                <ChevronDown
                                                    className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-site-muted"
                                                    aria-hidden="true"
                                                />
                                            </div>
                                            <InputError
                                                message={
                                                    errors.delivery_area_id
                                                }
                                                className={FIELD_ERROR_CLASS}
                                            />
                                        </div>

                                        <div className="grid gap-1.5">
                                            <Label htmlFor="profile-window">
                                                Delivery window{' '}
                                                <span className="font-normal text-site-muted">
                                                    (optional)
                                                </span>
                                            </Label>
                                            <div className="relative">
                                                <select
                                                    id="profile-window"
                                                    name="delivery_window"
                                                    defaultValue={
                                                        user.delivery_window ??
                                                        ''
                                                    }
                                                    className={
                                                        PROFILE_SELECT_CLASS
                                                    }
                                                >
                                                    <option value="">
                                                        Any time
                                                    </option>
                                                    {deliveryWindows.map(
                                                        (window) => (
                                                            <option
                                                                key={window}
                                                                value={window}
                                                            >
                                                                {window}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                                <ChevronDown
                                                    className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-site-muted"
                                                    aria-hidden="true"
                                                />
                                            </div>
                                            <InputError
                                                message={
                                                    errors.delivery_window
                                                }
                                                className={FIELD_ERROR_CLASS}
                                            />
                                        </div>
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="profile-allergies">
                                            Allergies{' '}
                                            <span className="font-normal text-site-muted">
                                                (optional)
                                            </span>
                                        </Label>
                                        <Input
                                            id="profile-allergies"
                                            name="allergies"
                                            type="text"
                                            maxLength={500}
                                            defaultValue={user.allergies ?? ''}
                                            placeholder="e.g. peanuts, shellfish"
                                            className="h-11 text-base md:text-base"
                                        />
                                        <InputError
                                            message={errors.allergies}
                                            className={FIELD_ERROR_CLASS}
                                        />
                                    </div>

                                    <button
                                        type="submit"
                                        disabled={processing}
                                        className="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full bg-site-accent px-6 text-sm font-bold text-site-on-accent transition-colors hover:bg-site-accent-strong disabled:pointer-events-none disabled:opacity-50 sm:w-auto md:text-base"
                                    >
                                        {processing && (
                                            <Spinner
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        )}
                                        Save details
                                    </button>
                                </>
                            )}
                        </Form>
                    </section>

                    {/* Password change: current password required, new one
                        confirmed, rules from the app's password defaults. */}
                    <section
                        aria-labelledby="password-heading"
                        className="rounded-2xl bg-site-surface p-4 shadow-sm md:p-5"
                    >
                        <h2
                            id="password-heading"
                            className="font-site-display text-xl font-bold text-site-text md:text-2xl"
                        >
                            Change password
                        </h2>
                        <p className="mt-1 text-sm leading-relaxed text-site-muted">
                            Confirm your current password to set a new one.
                        </p>

                        {passwordSaved && (
                            <div className="mt-4">
                                <SavedNotice
                                    title="Password updated!"
                                    body="Use your new password next time you sign in."
                                />
                            </div>
                        )}

                        <Form
                            action={`/${site.path}/profile/password`}
                            method="put"
                            options={{ preserveScroll: true }}
                            resetOnSuccess
                            className="mt-4 grid gap-3.5"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="current-password">
                                            Current password
                                        </Label>
                                        <Input
                                            id="current-password"
                                            name="current_password"
                                            type="password"
                                            required
                                            autoComplete="current-password"
                                            className="h-11 text-base md:text-base"
                                        />
                                        <InputError
                                            message={errors.current_password}
                                            className={FIELD_ERROR_CLASS}
                                        />
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="new-password">
                                            New password
                                        </Label>
                                        <Input
                                            id="new-password"
                                            name="password"
                                            type="password"
                                            required
                                            autoComplete="new-password"
                                            className="h-11 text-base md:text-base"
                                        />
                                        <InputError
                                            message={errors.password}
                                            className={FIELD_ERROR_CLASS}
                                        />
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="confirm-password">
                                            Confirm new password
                                        </Label>
                                        <Input
                                            id="confirm-password"
                                            name="password_confirmation"
                                            type="password"
                                            required
                                            autoComplete="new-password"
                                            className="h-11 text-base md:text-base"
                                        />
                                        <InputError
                                            message={
                                                errors.password_confirmation
                                            }
                                            className={FIELD_ERROR_CLASS}
                                        />
                                    </div>

                                    <p className="text-xs leading-relaxed text-site-muted">
                                        At least 12 characters, mixing upper
                                        and lower case letters, numbers and
                                        symbols.
                                    </p>

                                    <button
                                        type="submit"
                                        disabled={processing}
                                        className="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full bg-site-accent px-6 text-sm font-bold text-site-on-accent transition-colors hover:bg-site-accent-strong disabled:pointer-events-none disabled:opacity-50 sm:w-auto md:text-base"
                                    >
                                        {processing && (
                                            <Spinner
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        )}
                                        Update password
                                    </button>
                                </>
                            )}
                        </Form>
                    </section>
                </div>
            </div>
        </>
    );
}
