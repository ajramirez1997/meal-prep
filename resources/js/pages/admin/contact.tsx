import { Form, Head, router } from '@inertiajs/react';
import {
    Inbox,
    LoaderCircle,
    Mail,
    MapPin,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    CONTACT_TABS,
    type AdminArea,
    type AdminContactProps,
} from '@/components/admin/contact-types';
import { cn } from '@/lib/utils';

/** Navigates to the page with the tab query param replaced. */
function visitWith(changes: Record<string, string>) {
    router.get(
        '/admin/contact-settings',
        {
            tab: 'details',
            ...changes,
        },
        { preserveScroll: true },
    );
}

/**
 * The shared contact detail settings: one row per setting, stored as
 * single-element JSON arrays exactly like the seeder writes them — one
 * set of details for every storefront.
 */
function DetailsTab({ props }: { props: AdminContactProps }) {
    const details = props.details;

    return (
        <div className="grid gap-6">
            <Form action="/admin/contact-settings/details" method="post" className="grid gap-6">
                {({ processing, errors }) => (
                    <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900">
                        <div className="grid gap-4">
                            <div className="grid gap-1.5">
                                <Label htmlFor="details-phone">Phone</Label>
                                <Input
                                    id="details-phone"
                                    name="contact_phone"
                                    type="tel"
                                    maxLength={32}
                                    defaultValue={details.contact_phone ?? ''}
                                    placeholder="+63 917 555 0101"
                                    className="h-11"
                                />
                                <InputError message={errors.contact_phone} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="details-email">Email</Label>
                                <Input
                                    id="details-email"
                                    name="contact_email"
                                    type="email"
                                    maxLength={190}
                                    defaultValue={details.contact_email ?? ''}
                                    placeholder="hello@example.com"
                                    className="h-11"
                                />
                                <InputError message={errors.contact_email} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="details-address">Address</Label>
                                <textarea
                                    id="details-address"
                                    name="contact_address"
                                    rows={2}
                                    maxLength={255}
                                    defaultValue={details.contact_address ?? ''}
                                    placeholder="2F Onyx Building, Aguinaldo Highway, Imus, Cavite"
                                    className="border-input placeholder:text-muted-foreground flex w-full rounded-md border bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] dark:bg-slate-900 dark:text-slate-100"
                                />
                                <InputError message={errors.contact_address} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="details-hours">
                                    Opening hours
                                </Label>
                                <Input
                                    id="details-hours"
                                    name="opening_hours"
                                    type="text"
                                    maxLength={255}
                                    defaultValue={details.opening_hours ?? ''}
                                    placeholder="Monday to Saturday, 8:00 AM - 7:00 PM"
                                    className="h-11"
                                />
                                <InputError message={errors.opening_hours} />
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="details-facebook">
                                        Facebook page URL
                                    </Label>
                                    <Input
                                        id="details-facebook"
                                        name="social_facebook"
                                        type="text"
                                        maxLength={255}
                                        defaultValue={details.social_facebook ?? ''}
                                        placeholder="https://facebook.com/yourpage"
                                        className="h-11"
                                    />
                                    <InputError
                                        message={errors.social_facebook}
                                    />
                                </div>

                                <div className="grid gap-1.5">
                                    <Label htmlFor="details-messenger">
                                        Messenger link
                                    </Label>
                                    <Input
                                        id="details-messenger"
                                        name="social_messenger"
                                        type="text"
                                        maxLength={255}
                                        defaultValue={details.social_messenger ?? ''}
                                        placeholder="https://m.me/yourpage"
                                        className="h-11"
                                    />
                                    <InputError
                                        message={errors.social_messenger}
                                    />
                                </div>
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="details-map">
                                    Map query / location
                                </Label>
                                <Input
                                    id="details-map"
                                    name="map_query"
                                    type="text"
                                    maxLength={255}
                                    defaultValue={details.map_query ?? ''}
                                    placeholder="Aguinaldo Highway, Imus, Cavite"
                                    className="h-11"
                                />
                                <InputError message={errors.map_query} />
                            </div>
                        </div>

                        <Button
                            type="submit"
                            disabled={processing}
                            className="mt-6 h-10 rounded-full bg-slate-900 px-5 text-white hover:bg-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700"
                        >
                            {processing && (
                                <LoaderCircle
                                    className="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                            )}
                            Save contact details
                        </Button>
                    </section>
                )}
            </Form>
        </div>
    );
}

/** One delivery area row: identity, fee and state. */
function AreaRow({
    area,
    onEdit,
    onDelete,
}: {
    area: AdminArea;
    onEdit: () => void;
    onDelete: () => void;
}) {
    return (
        <li className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="truncate font-semibold text-slate-900 dark:text-slate-100">
                        {area.name}
                        {area.province !== null && (
                            <span className="font-normal text-slate-500 dark:text-slate-400">
                                {' '}
                                · {area.province}
                            </span>
                        )}
                    </p>
                    <p className="mt-0.5 text-sm font-semibold text-slate-700 tabular-nums dark:text-slate-300">
                        ₱{area.fee.toFixed(2)}
                    </p>
                </div>
                <span className="flex flex-wrap items-center justify-end gap-1.5">
                    {area.active ? (
                        <Badge className="border-transparent bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400">
                            Active
                        </Badge>
                    ) : (
                        <Badge className="border-transparent bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400">
                            Inactive
                        </Badge>
                    )}
                </span>
            </div>
            <div className="mt-3 flex gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    onClick={onEdit}
                    className="min-h-11 flex-1 rounded-full md:min-h-9 md:flex-none dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                >
                    <Pencil className="size-3.5" aria-hidden="true" />
                    Edit
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    onClick={onDelete}
                    className="min-h-11 flex-1 rounded-full text-red-600 hover:text-red-700 md:min-h-9 md:flex-none dark:border-slate-700 dark:bg-slate-900 dark:text-red-400 dark:hover:bg-slate-800 dark:hover:text-red-300"
                >
                    <Trash2 className="size-3.5" aria-hidden="true" />
                    Delete
                </Button>
            </div>
        </li>
    );
}

type AreaDialogState =
    | { mode: 'closed' }
    | { mode: 'add' }
    | { mode: 'edit'; area: AdminArea };

/** Shared bits for the dialog forms: a self-contained active switch. */
function ActiveSwitchField({
    defaultChecked,
    label,
    description,
}: {
    defaultChecked: boolean;
    label: string;
    description: string;
}) {
    const [checked, setChecked] = useState(defaultChecked);

    return (
        <>
            <button
                type="button"
                role="switch"
                aria-checked={checked}
                onClick={() => setChecked((value) => !value)}
                className="flex min-h-11 w-full cursor-pointer items-center justify-between gap-4 rounded-xl border border-slate-200 px-4 py-2 text-left transition-colors hover:opacity-90 dark:border-slate-800"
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
            <input type="hidden" name="active" value={checked ? '1' : '0'} />
        </>
    );
}

/**
 * The admin Contact Us page: three URL-driven tabs (?tab=) over one page —
 * the shared contact details, the shared delivery areas and the contact
 * form inbox. One set of data serves every storefront. The former
 * chatbot FAQ editor was retired — FAQs live in Meta's console now.
 */
export default function AdminContact(props: AdminContactProps) {
    const [areaDialog, setAreaDialog] = useState<AreaDialogState>({
        mode: 'closed',
    });
    const [pendingArea, setPendingArea] = useState<AdminArea | null>(null);

    return (
        <>
            <Head title="Contact Us">
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="grid gap-6 bg-slate-50 px-4 py-6 dark:bg-slate-950 md:px-6 lg:px-8">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                        Contact Us
                    </h1>
                    <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                        Contact details, delivery areas and the contact
                        inbox — shared by every storefront.
                    </p>
                </div>

                {props.success !== null && (
                    <div
                        role="status"
                        className="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300"
                    >
                        {props.success}
                    </div>
                )}

                {/* Tabs */}
                <div
                    role="tablist"
                    aria-label="Contact Us sections"
                    className="-mx-4 flex gap-1 overflow-x-auto px-4 pb-1 md:mx-0 md:flex-wrap md:px-0"
                >
                    {CONTACT_TABS.map((tab) => {
                        const selected = props.tab === tab.value;
                        const Icon =
                            tab.value === 'inbox'
                                ? Inbox
                                : tab.value === 'areas'
                                    ? MapPin
                                    : Mail;

                        return (
                            <button
                                key={tab.value}
                                type="button"
                                role="tab"
                                aria-selected={selected}
                                onClick={() => visitWith({ tab: tab.value })}
                                className={cn(
                                    'inline-flex min-h-11 shrink-0 cursor-pointer items-center gap-2 rounded-full px-4 text-sm font-medium transition-colors',
                                    selected
                                        ? 'bg-slate-900 text-white dark:bg-slate-800'
                                        : 'border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400 dark:hover:bg-slate-800',
                                )}
                            >
                                <Icon className="size-4" aria-hidden="true" />
                                {tab.label}
                                {tab.value === 'inbox' &&
                                    props.unreadCount > 0 && (
                                        <span
                                            className={cn(
                                                'inline-flex min-h-5 min-w-5 items-center justify-center rounded-full px-1.5 text-xs font-bold tabular-nums',
                                                selected
                                                    ? 'bg-white/20 text-white'
                                                    : 'bg-amber-100 text-amber-800 dark:bg-amber-500/10 dark:text-amber-400',
                                            )}
                                        >
                                            {props.unreadCount}
                                        </span>
                                    )}
                            </button>
                        );
                    })}
                </div>

                {/* Tab panels */}
                {props.tab === 'details' && <DetailsTab props={props} />}

                {props.tab === 'areas' && (
                    <div className="grid gap-6">
                        <div className="flex justify-end">
                            <Button
                                onClick={() => setAreaDialog({ mode: 'add' })}
                                className="min-h-11 rounded-full bg-slate-900 text-white hover:bg-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700"
                            >
                                <Plus className="size-4" aria-hidden="true" />
                                Add area
                            </Button>
                        </div>

                        {props.areas.length === 0 ? (
                            <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center dark:border-slate-700 dark:bg-slate-900">
                                <MapPin
                                    className="mx-auto size-8 text-slate-300 dark:text-slate-600"
                                    aria-hidden="true"
                                />
                                <p className="mt-3 font-semibold text-slate-900 dark:text-slate-100">
                                    No delivery areas yet
                                </p>
                                <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                    Add the first area — areas are shared by
                                    every storefront.
                                </p>
                            </div>
                        ) : (
                            <ul className="grid gap-3 md:grid-cols-2">
                                {props.areas.map((area) => (
                                    <AreaRow
                                        key={area.id}
                                        area={area}
                                        onEdit={() =>
                                            setAreaDialog({
                                                mode: 'edit',
                                                area,
                                            })
                                        }
                                        onDelete={() => setPendingArea(area)}
                                    />
                                ))}
                            </ul>
                        )}
                    </div>
                )}

                {props.tab === 'inbox' && (
                    <div className="grid gap-4">
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            Messages from the contact forms on every
                            storefront, in one inbox.
                        </p>

                        {props.messages.length === 0 ? (
                            <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center dark:border-slate-700 dark:bg-slate-900">
                                <Inbox
                                    className="mx-auto size-8 text-slate-300 dark:text-slate-600"
                                    aria-hidden="true"
                                />
                                <p className="mt-3 font-semibold text-slate-900 dark:text-slate-100">
                                    No messages
                                </p>
                                <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                    New contact form messages land here.
                                </p>
                            </div>
                        ) : (
                            <ul className="grid gap-3">
                                {props.messages.map((message) => (
                                    <li
                                        key={message.id}
                                        className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="font-semibold text-slate-900 dark:text-slate-100">
                                                    {message.name}
                                                </p>
                                                <p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400" title={message.phone !== null ? `${message.email} · ${message.phone}` : message.email}>
                                                    {message.email}
                                                    {message.phone !== null &&
                                                        ` · ${message.phone}`}
                                                </p>
                                            </div>
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                {message.handled ? (
                                                    <Badge className="border-transparent bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400">
                                                        Handled
                                                    </Badge>
                                                ) : (
                                                    <Badge className="border-transparent bg-amber-100 text-amber-800 dark:bg-amber-500/10 dark:text-amber-400">
                                                        Unread
                                                    </Badge>
                                                )}
                                            </div>
                                        </div>

                                        <p className="mt-3 text-sm leading-relaxed text-slate-700 dark:text-slate-300">
                                            {message.message}
                                        </p>

                                        <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                                            <p className="text-xs text-slate-500 dark:text-slate-400">
                                                {message.created_at_formatted}
                                                {message.handled &&
                                                    message.handled_at_formatted !==
                                                        null &&
                                                    ` · handled ${message.handled_at_formatted}`}
                                            </p>
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    router.post(
                                                        `/admin/contact-messages/${message.id}/toggle-handled`,
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                                className="min-h-11 rounded-full md:min-h-9 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                                            >
                                                {message.handled
                                                    ? 'Mark unhandled'
                                                    : 'Mark handled'}
                                            </Button>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                )}

            </div>

            {/* Add / edit delivery area dialog (upsert endpoint). */}
            <Dialog
                open={areaDialog.mode !== 'closed'}
                onOpenChange={(open) => {
                    if (!open) {
                        setAreaDialog({ mode: 'closed' });
                    }
                }}
            >
                <DialogContent className="max-h-[85dvh] overflow-y-auto border-slate-200 bg-white sm:max-w-lg dark:border-slate-800 dark:bg-slate-900">
                    {areaDialog.mode !== 'closed' && (
                        <Form
                            key={`area-${areaDialog.mode === 'edit' ? areaDialog.area.id : 'new'}`}
                            action="/admin/contact-settings/areas"
                            method="post"
                            className="grid gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <DialogHeader>
                                        <DialogTitle>
                                            {areaDialog.mode === 'edit'
                                                ? 'Edit delivery area'
                                                : 'Add delivery area'}
                                        </DialogTitle>
                                        <DialogDescription className="text-left">
                                            Fees are shown on the contact
                                            pages of every storefront and
                                            charged at checkout.
                                        </DialogDescription>
                                    </DialogHeader>

                                    {areaDialog.mode === 'edit' && (
                                        <input
                                            type="hidden"
                                            name="id"
                                            value={areaDialog.area.id}
                                        />
                                    )}

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="area-name">Name</Label>
                                        <Input
                                            id="area-name"
                                            name="name"
                                            type="text"
                                            required
                                            maxLength={80}
                                            defaultValue={
                                                areaDialog.mode === 'edit'
                                                    ? areaDialog.area.name
                                                    : ''
                                            }
                                            placeholder="Imus"
                                            className="h-11"
                                        />
                                        <InputError message={errors.name} />
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="area-province">
                                            Province (optional)
                                        </Label>
                                        <Input
                                            id="area-province"
                                            name="province"
                                            type="text"
                                            maxLength={80}
                                            defaultValue={
                                                areaDialog.mode === 'edit'
                                                    ? (areaDialog.area.province ??
                                                        '')
                                                    : ''
                                            }
                                            placeholder="Cavite"
                                            className="h-11"
                                        />
                                        <InputError message={errors.province} />
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="area-fee">Fee (₱)</Label>
                                        <Input
                                            id="area-fee"
                                            name="fee"
                                            type="number"
                                            required
                                            min={0}
                                            max={10000}
                                            step="0.01"
                                            inputMode="decimal"
                                            defaultValue={
                                                areaDialog.mode === 'edit'
                                                    ? areaDialog.area.fee
                                                    : ''
                                            }
                                            className="h-11"
                                        />
                                        <InputError message={errors.fee} />
                                    </div>

                                    <ActiveSwitchField
                                        defaultChecked={
                                            areaDialog.mode === 'edit'
                                                ? areaDialog.area.active
                                                : true
                                        }
                                        label="Active"
                                        description="Inactive areas are hidden from every storefront."
                                    />

                                    <DialogFooter>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() =>
                                                setAreaDialog({ mode: 'closed' })
                                            }
                                            className="h-10 rounded-full px-5 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                                        >
                                            Cancel
                                        </Button>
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
                                            Save area
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    )}
                </DialogContent>
            </Dialog>

            {/* Delete area confirmation. */}
            <Dialog
                open={pendingArea !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingArea(null);
                    }
                }}
            >
                <DialogContent className="border-slate-200 bg-white sm:max-w-md dark:border-slate-800 dark:bg-slate-900">
                    <DialogHeader>
                        <DialogTitle>Delete this delivery area?</DialogTitle>
                        <DialogDescription className="text-left">
                            “{pendingArea?.name}” will no longer be offered at
                            checkout. This cannot be undone.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setPendingArea(null)}
                            className="min-h-11 rounded-full dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                        >
                            Keep area
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={() => {
                                if (pendingArea === null) {
                                    return;
                                }
                                router.delete(
                                    `/admin/contact-settings/areas/${pendingArea.id}`,
                                    {
                                        preserveScroll: true,
                                        onFinish: () => setPendingArea(null),
                                    },
                                );
                            }}
                            className="min-h-11 rounded-full"
                        >
                            <Trash2 className="size-4" aria-hidden="true" />
                            Delete area
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

        </>
    );
}
