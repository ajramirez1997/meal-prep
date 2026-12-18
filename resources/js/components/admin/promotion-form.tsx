import { Form, Link } from '@inertiajs/react';
import { CalendarClock, Image, LoaderCircle, MailCheck, Megaphone, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    DISCOUNT_OPTIONS,
    type AdminPromotion,
    type DiscountTypeValue,
} from '@/components/admin/promotion-types';
import { cn } from '@/lib/utils';

type FormErrors = Partial<Record<string, string>>;

type Props = {
    /** Null on the create page; the promotion being edited otherwise. */
    promotion: AdminPromotion | null;
};

/**
 * A labeled switch row (active / email this promotion): one 44px-tall
 * button toggles it. The hidden input that submits "1"/"0" is rendered by
 * the caller, so an unchecked switch still submits an explicit value.
 */
function SwitchRow({
    label,
    description,
    checked,
    onChange,
}: {
    label: string;
    description: string;
    checked: boolean;
    onChange: () => void;
}) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            onClick={onChange}
            className="flex min-h-11 w-full cursor-pointer items-center justify-between gap-4 rounded-xl px-1 py-1 text-left transition-colors hover:opacity-90"
        >
            <span className="min-w-0">
                <span className="block text-sm font-semibold text-slate-900 dark:text-slate-100">
                    {label}
                </span>
                <span className="mt-0.5 block text-xs leading-relaxed text-slate-500 dark:text-slate-400">
                    {description}
                </span>
            </span>
            <span
                aria-hidden="true"
                className={cn(
                    'flex h-6 w-11 shrink-0 items-center rounded-full p-0.5 transition-colors',
                    checked ? 'bg-slate-900 dark:bg-slate-100' : 'bg-slate-300 dark:bg-slate-700',
                )}
            >
                <span
                    className={cn(
                        'size-5 rounded-full bg-white shadow transition-transform',
                        checked && 'translate-x-5',
                    )}
                />
            </span>
        </button>
    );
}

/**
 * The storefront preview panel: the promotion rendered as the top
 * announcement bar and the hero promo block every storefront shows.
 */
function PreviewPanel({
    title,
    description,
    discountLabel,
    startsAt,
    endsAt,
}: {
    title: string;
    description: string;
    discountLabel: string | null;
    startsAt: string;
    endsAt: string;
}) {
    return (
        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900">
            <h2 className="text-sm font-bold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                Storefront preview
            </h2>
            <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">
                How the promotion will read on every storefront.
            </p>

            <div className="mt-4 grid gap-4">
                {/* Top announcement bar mockup */}
                <div className="rounded-xl bg-slate-900 px-4 py-3 dark:ring-1 dark:ring-slate-700" aria-hidden="true">
                    <p className="truncate text-center text-sm font-semibold text-white">
                        {title !== ''
                            ? `${title}`
                            : 'Your promotion title appears here'}
                    </p>
                </div>

                {/* Hero promo block mockup */}
                <div className="rounded-xl border-2 border-dashed border-indigo-200 bg-indigo-50/50 p-4 dark:border-indigo-500/30 dark:bg-indigo-500/10">
                    <span className="inline-flex items-center gap-1.5 rounded-full bg-indigo-600 px-3 py-1 text-xs font-bold tracking-wide text-white uppercase">
                        <Megaphone className="size-3" aria-hidden="true" />
                        Promotion
                    </span>
                    <p className="mt-3 text-lg leading-snug font-bold text-slate-900 dark:text-slate-100">
                        {title !== ''
                            ? title
                            : 'Your promotion title appears here'}
                    </p>
                    <p className="mt-1.5 text-sm leading-relaxed text-slate-600 dark:text-slate-400">
                        {description !== ''
                            ? description
                            : 'The description shown under the title in the hero block.'}
                    </p>
                    <div className="mt-3 flex flex-wrap items-center gap-2">
                        {discountLabel !== null && (
                            <Badge className="border-transparent bg-indigo-600 text-white">
                                {discountLabel}
                            </Badge>
                        )}
                        {startsAt !== '' && endsAt !== '' && (
                            <span className="inline-flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
                                <CalendarClock
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                                {startsAt} → {endsAt}
                            </span>
                        )}
                    </div>
                </div>
            </div>
        </section>
    );
}

/**
 * The shared create/edit promotion form. Submissions go through Inertia's
 * <Form> (multipart is handled automatically for the banner). Toggle state
 * lives in React and is submitted via hidden inputs. A live preview panel
 * follows the typed content.
 */
export default function PromotionForm({ promotion }: Props) {
    const isEdit = promotion !== null;

    const [discountType, setDiscountType] = useState<DiscountTypeValue>(
        promotion?.discount_type ?? 'none',
    );
    const [active, setActive] = useState(promotion?.active ?? true);
    const [emailEnabled, setEmailEnabled] = useState(
        promotion?.email_enabled ?? false,
    );
    const [removeBanner, setRemoveBanner] = useState(false);
    const [newBannerName, setNewBannerName] = useState<string | null>(null);
    const [newBannerPreview, setNewBannerPreview] = useState<string | null>(null);
    const [title, setTitle] = useState(promotion?.title ?? '');
    const [description, setDescription] = useState(
        promotion?.description ?? '',
    );

    const fileRef = useRef<HTMLInputElement>(null);

    // Object URLs must be revoked when replaced or on unmount.
    useEffect(() => {
        return () => {
            if (newBannerPreview !== null) {
                URL.revokeObjectURL(newBannerPreview);
            }
        };
    }, [newBannerPreview]);

    const pickBanner = (file: File | null) => {
        if (newBannerPreview !== null) {
            URL.revokeObjectURL(newBannerPreview);
        }

        if (file === null) {
            setNewBannerName(null);
            setNewBannerPreview(null);

            return;
        }

        setNewBannerName(file.name);
        setNewBannerPreview(URL.createObjectURL(file));
        setRemoveBanner(false);
    };

    const clearBanner = () => {
        if (fileRef.current !== null) {
            fileRef.current.value = '';
        }
        pickBanner(null);
        setRemoveBanner(true);
    };

    const previewUrl = (() => {
        if (newBannerPreview !== null) {
            return newBannerPreview;
        }

        if (removeBanner || promotion === null || promotion.banner_url == null) {
            return null;
        }

        return promotion.banner_url;
    })();

    // The preview shows the typed content; in edit mode it falls back to
    // the saved description until the admin retypes it.
    const previewDescription = description !== ''
        ? description
        : (promotion?.description ?? '');
    const previewDiscount =
        discountType === 'none'
            ? null
            : (promotion?.discount_label ??
                (discountType === 'percent' ? '15%' : '₱100'));
    const previewStarts = promotion?.starts_at_formatted ?? '';
    const previewEnds = promotion?.ends_at_formatted ?? '';

    return (
        <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_360px] lg:items-start">
            <Form
                action={isEdit ? `/admin/promotions/${promotion.id}` : '/admin/promotions'}
                method={isEdit ? 'put' : 'post'}
                className="grid min-w-0 gap-6"
            >
                {({ processing, errors, progress }) => (
                    <>
                        {/* Basics */}
                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="text-sm font-bold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                Basics
                            </h2>

                            <div className="mt-4 grid gap-4">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="promotion-title">
                                        Title
                                    </Label>
                                    <Input
                                        id="promotion-title"
                                        name="title"
                                        type="text"
                                        required
                                        maxLength={120}
                                        defaultValue={promotion?.title ?? ''}
                                        onChange={(event) =>
                                            setTitle(event.target.value)
                                        }
                                        placeholder="Weekend Feast Deal"
                                        className="h-11"
                                    />
                                    <InputError message={errors.title} />
                                </div>

                                <div className="grid gap-1.5">
                                    <Label htmlFor="promotion-description">
                                        Description
                                    </Label>
                                    <textarea
                                        id="promotion-description"
                                        name="description"
                                        required
                                        rows={3}
                                        maxLength={1000}
                                        defaultValue={promotion?.description ?? ''}
                                        onChange={(event) =>
                                            setDescription(event.target.value)
                                        }
                                        placeholder="Free delivery on subscription orders this weekend."
                                        className="border-input placeholder:text-muted-foreground flex w-full rounded-md border bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] dark:bg-slate-900 dark:text-slate-100"
                                    />
                                    <InputError message={errors.description} />
                                </div>
                            </div>
                        </section>

                        {/* Schedule */}
                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="text-sm font-bold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                Schedule
                            </h2>

                            <div className="mt-4 grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="promotion-starts">
                                        Starts
                                    </Label>
                                    <Input
                                        id="promotion-starts"
                                        name="starts_at"
                                        type="datetime-local"
                                        required
                                        defaultValue={
                                            promotion?.starts_at_local ?? ''
                                        }
                                        className="h-11"
                                    />
                                    <InputError message={errors.starts_at} />
                                </div>

                                <div className="grid gap-1.5">
                                    <Label htmlFor="promotion-ends">Ends</Label>
                                    <Input
                                        id="promotion-ends"
                                        name="ends_at"
                                        type="datetime-local"
                                        required
                                        defaultValue={
                                            promotion?.ends_at_local ?? ''
                                        }
                                        className="h-11"
                                    />
                                    <InputError message={errors.ends_at} />
                                </div>
                            </div>
                        </section>

                        {/* Discount */}
                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="text-sm font-bold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                Discount (optional)
                            </h2>

                            <div className="mt-4 grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="promotion-discount-type">
                                        Discount type
                                    </Label>
                                    <input
                                        type="hidden"
                                        name="discount_type"
                                        value={discountType}
                                    />
                                    <Select
                                        value={discountType}
                                        onValueChange={(value) =>
                                            setDiscountType(
                                                value as DiscountTypeValue,
                                            )
                                        }
                                    >
                                        <SelectTrigger
                                            id="promotion-discount-type"
                                            aria-label="Discount type"
                                            className="h-11 w-full rounded-xl border-slate-300 bg-white text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
                                        >
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent className="border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                                            {DISCOUNT_OPTIONS.map((option) => (
                                                <SelectItem
                                                    key={option.value}
                                                    value={option.value}
                                                >
                                                    {option.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={errors.discount_type}
                                    />
                                </div>

                                {discountType !== 'none' && (
                                    <div className="grid gap-1.5">
                                        <Label
                                            htmlFor="promotion-discount-value"
                                        >
                                            {discountType === 'percent'
                                                ? 'Percentage (max 100)'
                                                : 'Amount (₱)'}
                                        </Label>
                                        <div className="relative">
                                            {discountType === 'fixed' && (
                                                <span className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm font-semibold text-slate-500 dark:text-slate-400">
                                                    ₱
                                                </span>
                                            )}
                                            <Input
                                                id="promotion-discount-value"
                                                name="discount_value"
                                                type="number"
                                                required
                                                min={0}
                                                max={
                                                    discountType === 'percent'
                                                        ? 100
                                                        : 100000
                                                }
                                                step={
                                                    discountType === 'percent'
                                                        ? '1'
                                                        : '0.01'
                                                }
                                                inputMode="decimal"
                                                defaultValue={
                                                    promotion?.discount_value ??
                                                    ''
                                                }
                                                className={cn(
                                                    'h-11',
                                                    discountType === 'fixed'
                                                        ? 'pl-8'
                                                        : 'pr-8',
                                                )}
                                            />
                                            {discountType === 'percent' && (
                                                <span className="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-sm font-semibold text-slate-500 dark:text-slate-400">
                                                    %
                                                </span>
                                            )}
                                        </div>
                                        <InputError
                                            message={errors.discount_value}
                                        />
                                    </div>
                                )}
                            </div>
                        </section>

                        {/* Banner */}
                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="text-sm font-bold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                Banner (optional)
                            </h2>

                            <div className="mt-4 flex flex-col items-start gap-4 sm:flex-row">
                                <div
                                    className={cn(
                                        'flex h-24 w-40 shrink-0 items-center justify-center overflow-hidden rounded-xl border-2 border-dashed bg-slate-50 dark:bg-slate-950',
                                        removeBanner
                                            ? 'border-red-300 dark:border-red-500/40'
                                            : 'border-slate-300 dark:border-slate-700',
                                    )}
                                >
                                    {previewUrl !== null ? (
                                        <img
                                            src={previewUrl}
                                            alt={
                                                promotion?.title ??
                                                'New promotion banner'
                                            }
                                            className="size-full object-cover"
                                        />
                                    ) : (
                                        <Image
                                            className="size-8 text-slate-300 dark:text-slate-600"
                                            aria-hidden="true"
                                        />
                                    )}
                                </div>

                                <div className="min-w-0 flex-1">
                                    <Label
                                        htmlFor="promotion-banner"
                                        className="sr-only"
                                    >
                                        Promotion banner
                                    </Label>
                                    <input
                                        ref={fileRef}
                                        id="promotion-banner"
                                        name="banner"
                                        type="file"
                                        accept=".jpg,.jpeg,.png,.webp"
                                        onChange={(event) =>
                                            pickBanner(
                                                event.target.files?.[0] ?? null,
                                            )
                                        }
                                        className="block w-full text-sm text-slate-600 file:mr-3 file:cursor-pointer file:rounded-full file:border-0 file:bg-slate-900 file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-white hover:file:bg-slate-700 dark:text-slate-400 dark:file:bg-slate-800 dark:hover:file:bg-slate-700"
                                    />
                                    <p className="mt-2 text-xs text-slate-500 dark:text-slate-400">
                                        JPG, PNG or WebP, up to 2 MB.
                                        {newBannerName !== null &&
                                            ` Selected: ${newBannerName}`}
                                    </p>

                                    {promotion?.banner_url != null &&
                                        promotion.banner_url !== '' && (
                                            <div className="mt-2 flex flex-wrap items-center gap-2">
                                                <Badge
                                                    variant="outline"
                                                    className="border-slate-200 text-slate-600 dark:border-slate-700 dark:text-slate-400"
                                                >
                                                    Current banner shown
                                                </Badge>
                                                {!removeBanner && (
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={clearBanner}
                                                        className="min-h-11 text-red-600 hover:text-red-700 md:min-h-9 dark:text-red-400 dark:hover:text-red-300"
                                                    >
                                                        <X
                                                            className="size-3.5"
                                                            aria-hidden="true"
                                                        />
                                                        Remove banner
                                                    </Button>
                                                )}
                                            </div>
                                        )}
                                    {removeBanner && (
                                        <p className="mt-1 text-xs font-semibold text-red-600 dark:text-red-400">
                                            Current banner will be removed on
                                            save.
                                        </p>
                                    )}
                                    <input
                                        type="hidden"
                                        name="remove_banner"
                                        value={removeBanner ? '1' : '0'}
                                    />
                                    <InputError message={errors.banner} />
                                </div>
                            </div>

                            {progress != null && progress.percentage != null && (
                                <div className="mt-3 h-1.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                    <div
                                        className="h-full rounded-full bg-slate-900 transition-all dark:bg-slate-100"
                                        style={{
                                            width: `${progress.percentage}%`,
                                        }}
                                    />
                                </div>
                            )}
                        </section>

                        {/* Visibility */}
                        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900">
                            <h2 className="text-sm font-bold tracking-wide text-slate-500 uppercase dark:text-slate-400">
                                Visibility
                            </h2>
                            <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                Promotions apply to every storefront.
                            </p>

                            <div className="mt-4 grid gap-3">
                                <div className="rounded-xl border border-slate-200 px-4 py-2 dark:border-slate-800">
                                    <SwitchRow
                                        label="Active"
                                        description="Only active promotions within their window show on every site."
                                        checked={active}
                                        onChange={() =>
                                            setActive((value) => !value)
                                        }
                                    />
                                    <input
                                        type="hidden"
                                        name="active"
                                        value={active ? '1' : '0'}
                                    />
                                </div>

                                <div className="rounded-xl border border-slate-200 px-4 py-2 dark:border-slate-800">
                                    <SwitchRow
                                        label="Email this promotion"
                                        description="Queued for verified customers who opted in to promotional emails."
                                        checked={emailEnabled}
                                        onChange={() =>
                                            setEmailEnabled((value) => !value)
                                        }
                                    />
                                    <input
                                        type="hidden"
                                        name="email_enabled"
                                        value={emailEnabled ? '1' : '0'}
                                    />
                                    {emailEnabled && (
                                        <p className="mt-2 flex items-start gap-2 border-t border-slate-100 pt-3 text-xs leading-relaxed text-indigo-700 dark:border-slate-800 dark:text-indigo-300">
                                            <MailCheck
                                                className="mt-0.5 size-4 shrink-0"
                                                aria-hidden="true"
                                            />
                                            Queued: subscribers receive this
                                            once the promotion starts.
                                        </p>
                                    )}
                                </div>
                            </div>
                        </section>

                        <div className="flex flex-col gap-3 sm:flex-row">
                            <Button
                                type="submit"
                                disabled={processing}
                                className="h-10 rounded-full bg-slate-900 px-5 text-white hover:bg-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700"
                            >
                                {processing && (
                                    <LoaderCircle
                                        className="size-4 animate-spin"
                                        aria-hidden="true"
                                    />
                                )}
                                {isEdit
                                    ? 'Save changes'
                                    : 'Add promotion'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                asChild
                                className="h-10 rounded-full px-5 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                            >
                                <Link href="/admin/promotions">Cancel</Link>
                            </Button>
                        </div>
                    </>
                )}
            </Form>

            <div className="lg:sticky lg:top-24">
                <PreviewPanel
                    title={title}
                    description={previewDescription}
                    discountLabel={previewDiscount}
                    startsAt={previewStarts}
                    endsAt={previewEnds}
                />
            </div>
        </div>
    );
}
