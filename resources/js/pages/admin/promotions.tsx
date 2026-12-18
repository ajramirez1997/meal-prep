import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    LoaderCircle,
    Mail,
    Megaphone,
    Pencil,
    Plus,
    Send,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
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
import type {
    AdminPromotion,
    PaginatedPromotions,
    PromotionStatus,
    PromotionStatusFlag,
} from '@/components/admin/promotion-types';
import DragScrollContainer from '@/components/admin/drag-scroll-container';
import { cn } from '@/lib/utils';

type Props = {
    promotions: PaginatedPromotions;
    stats: { total: number; running: number; scheduled: number; ended: number };
    /** Redirect flag the controller sets; drives the success banner. */
    status: PromotionStatusFlag | null;
};

const STATUS_MESSAGES: Record<NonNullable<Props['status']>, string> = {
    created: 'Promotion added.',
    updated: 'Changes saved.',
    deleted: 'Promotion deleted.',
    delete_blocked:
        'Running promotions cannot be deleted — deactivate the promotion instead.',
    test_sent: 'Test email sent to you.',
    test_failed: 'The test email could not be sent — check the mail settings.',
    email_on:
        'Queued: subscribers receive this once the promotion starts.',
    email_off: 'The promotion will not be emailed to subscribers.',
};

const STATUS_BADGES: Record<PromotionStatus, { label: string; className: string }> = {
    running: {
        label: 'Running',
        className:
            'border-transparent bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400',
    },
    scheduled: {
        label: 'Scheduled',
        className:
            'border-transparent bg-sky-100 text-sky-700 dark:bg-sky-500/10 dark:text-sky-400',
    },
    ended: {
        label: 'Ended',
        className:
            'border-transparent bg-amber-100 text-amber-800 dark:bg-amber-500/10 dark:text-amber-400',
    },
    inactive: {
        label: 'Inactive',
        className:
            'border-transparent bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400',
    },
};

function StatusBadge({ promotion }: { promotion: AdminPromotion }) {
    const badge = STATUS_BADGES[promotion.status];

    return (
        <Badge className={badge.className} title={badge.label}>
            {badge.label}
        </Badge>
    );
}

/** One uniform round thumbnail (banner or neutral placeholder). */
function PromotionThumb({ promotion }: { promotion: AdminPromotion }) {
    return (
        <span className="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-full border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-800">
            {promotion.banner_url !== null ? (
                <img
                    src={promotion.banner_url}
                    alt=""
                    loading="lazy"
                    className="size-full object-cover"
                />
            ) : (
                <Megaphone
                    className="size-5 text-slate-300 dark:text-slate-600"
                    aria-hidden="true"
                />
            )}
        </span>
    );
}

/** The email opt-in switch + queued stamp + send/failed counts. */
function EmailCell({ promotion }: { promotion: AdminPromotion }) {
    return (
        <span className="flex flex-col gap-1">
            <span className="flex items-center gap-2">
                <button
                    type="button"
                    role="switch"
                    aria-checked={promotion.email_enabled}
                    aria-label={`Email this promotion: ${promotion.email_enabled ? 'on' : 'off'}`}
                    onClick={() =>
                        router.post(
                            `/admin/promotions/${promotion.id}/toggle-email`,
                            {},
                            { preserveScroll: true },
                        )
                    }
                    className="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg px-1 py-1 text-left transition-colors hover:opacity-90 md:min-h-9"
                >
                    <span
                        aria-hidden="true"
                        className={cn(
                            'flex h-5 w-9 shrink-0 items-center rounded-full p-0.5 transition-colors',
                            promotion.email_enabled
                                ? 'bg-slate-900 dark:bg-slate-100'
                                : 'bg-slate-300 dark:bg-slate-700',
                        )}
                    >
                        <span
                            className={cn(
                                'size-4 rounded-full bg-white shadow transition-transform',
                                promotion.email_enabled && 'translate-x-4',
                            )}
                        />
                    </span>
                    <span className="text-xs font-medium text-slate-600 dark:text-slate-400">
                        {promotion.email_enabled ? 'Email on' : 'Email off'}
                    </span>
                </button>
            </span>
            <span className="flex flex-wrap items-center gap-1.5 text-xs text-slate-500 tabular-nums dark:text-slate-400">
                {promotion.email_queued_at && (
                    <Badge
                        variant="outline"
                        className="border-indigo-200 bg-indigo-50 px-1.5 py-0 text-[10px] text-indigo-700 dark:border-indigo-500/40 dark:bg-indigo-500/10 dark:text-indigo-400"
                        title="Queued: subscribers receive this once the promotion starts"
                    >
                        Queued
                    </Badge>
                )}
                <span>
                    Sent {promotion.sent_count} · Failed{' '}
                    {promotion.failed_count}
                </span>
            </span>
        </span>
    );
}

function EditButton({ promotion }: { promotion: AdminPromotion }) {
    return (
        <Button
            variant="outline"
            size="sm"
            asChild
            className="min-h-11 rounded-full md:min-h-9 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
        >
            <Link href={`/admin/promotions/${promotion.id}/edit`}>
                <Pencil className="size-3.5" aria-hidden="true" />
                Edit
            </Link>
        </Button>
    );
}

/**
 * The admin Promotions list: every promotion newest first with lifecycle
 * badges, the email opt-in switch (queued stamp + send counts), the admin
 * test email and the running-promotions-cannot-be-deleted rule.
 */
export default function AdminPromotions({
    promotions,
    stats,
    status,
}: Props) {
    const [pendingDelete, setPendingDelete] = useState<AdminPromotion | null>(
        null,
    );
    const [sendingTestFor, setSendingTestFor] = useState<number | null>(null);

    const sendTest = (promotion: AdminPromotion) => {
        setSendingTestFor(promotion.id);
        router.post(
            `/admin/promotions/${promotion.id}/send-test`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setSendingTestFor(null),
            },
        );
    };

    const goToPage = (page: number) => {
        router.get(
            '/admin/promotions',
            { page: String(page) },
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Promotions">
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="grid gap-6 bg-slate-50 px-4 py-6 dark:bg-slate-950 md:px-6 lg:px-8">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                            Promotions
                        </h1>
                        <p className="mt-1 text-sm text-slate-600 dark:text-slate-400">
                            Announcement bars and hero promo blocks — every
                            promotion runs on all storefronts.
                        </p>
                    </div>
                    <Button
                        asChild
                        className="min-h-11 rounded-full bg-slate-900 text-white hover:bg-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700"
                    >
                        <Link href="/admin/promotions/create">
                            <Plus className="size-4" aria-hidden="true" />
                            Add promotion
                        </Link>
                    </Button>
                </div>

                {status !== null && (
                    <div
                        role="status"
                        className={cn(
                            'rounded-2xl border px-4 py-3 text-sm font-medium',
                            status === 'test_failed' ||
                                status === 'delete_blocked'
                                ? 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300'
                                : 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-300',
                        )}
                    >
                        {STATUS_MESSAGES[status]}
                    </div>
                )}

                {/* Stat chips */}
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {[
                        { label: 'Total promotions', value: stats.total },
                        { label: 'Running now', value: stats.running },
                        { label: 'Scheduled', value: stats.scheduled },
                        { label: 'Ended', value: stats.ended },
                    ].map((chip) => (
                        <div
                            key={chip.label}
                            className="rounded-2xl border border-slate-200 bg-white px-4 py-2.5 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                        >
                            <p className="text-lg leading-tight font-bold text-slate-900 tabular-nums dark:text-slate-100">
                                {chip.value}
                            </p>
                            <p className="text-xs font-medium text-slate-500 dark:text-slate-400">
                                {chip.label}
                            </p>
                        </div>
                    ))}
                </div>

                {promotions.data.length === 0 ? (
                    <div className="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center dark:border-slate-700 dark:bg-slate-900">
                        <Megaphone
                            className="mx-auto size-8 text-slate-300 dark:text-slate-600"
                            aria-hidden="true"
                        />
                        <p className="mt-3 font-semibold text-slate-900 dark:text-slate-100">
                            No promotions yet
                        </p>
                        <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            Add your first promotion to announce it on the
                            storefronts.
                        </p>
                    </div>
                ) : (
                    <>
                        {/* Desktop table */}
                        <div className="hidden overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm md:block dark:border-slate-800 dark:bg-slate-900">
                            <DragScrollContainer className="px-0.5 py-1">
                            <table className="w-full min-w-[52rem] text-sm">
                                <thead>
                                    <tr className="border-b border-slate-200 bg-slate-50 text-left text-xs font-bold tracking-wide text-slate-500 uppercase dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-400">
                                        <th scope="col" className="px-4 py-3 font-bold">
                                            Promotion
                                        </th>
                                        <th scope="col" className="px-4 py-3 font-bold">
                                            Discount
                                        </th>
                                        <th scope="col" className="px-4 py-3 font-bold">
                                            Schedule
                                        </th>
                                        <th scope="col" className="px-4 py-3 font-bold">
                                            Status
                                        </th>
                                        <th scope="col" className="px-4 py-3 font-bold">
                                            Email
                                        </th>
                                        <th scope="col" className="px-4 py-3 text-right font-bold">
                                            <span className="sr-only">
                                                Actions
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {promotions.data.map((promotion) => (
                                        <tr
                                            key={promotion.id}
                                            className="border-b border-slate-100 transition-colors last:border-0 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50"
                                        >
                                            <td className="px-4 py-3">
                                                <span className="flex items-center gap-3">
                                                    <PromotionThumb
                                                        promotion={promotion}
                                                    />
                                                    <span className="min-w-0">
                                                        <span className="block max-w-56 truncate font-semibold text-slate-900 dark:text-slate-100" title={promotion.title}>
                                                            {promotion.title}
                                                        </span>
                                                        <span className="block max-w-56 truncate text-xs text-slate-500 dark:text-slate-400" title={promotion.description}>
                                                            {
                                                                promotion.description
                                                            }
                                                        </span>
                                                    </span>
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 font-semibold text-slate-900 tabular-nums dark:text-slate-100">
                                                {promotion.discount_label ??
                                                    '—'}
                                            </td>
                                            <td className="px-4 py-3 text-slate-600 dark:text-slate-400">
                                                <span className="block text-xs">
                                                    {
                                                        promotion.starts_at_formatted
                                                    }
                                                </span>
                                                <span className="block text-xs">
                                                    → {promotion.ends_at_formatted}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3">
                                                <StatusBadge
                                                    promotion={promotion}
                                                />
                                            </td>
                                            <td className="px-4 py-3">
                                                <EmailCell
                                                    promotion={promotion}
                                                />
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <span className="flex justify-end gap-2">
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={
                                                            sendingTestFor !==
                                                            null
                                                        }
                                                        onClick={() =>
                                                            sendTest(promotion)
                                                        }
                                                        className="min-h-11 rounded-full md:min-h-9 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                                                    >
                                                        {sendingTestFor ===
                                                        promotion.id ? (
                                                            <LoaderCircle
                                                                className="size-3.5 animate-spin"
                                                                aria-hidden="true"
                                                            />
                                                        ) : (
                                                            <Send
                                                                className="size-3.5"
                                                                aria-hidden="true"
                                                            />
                                                        )}
                                                        Send test
                                                    </Button>
                                                    <EditButton
                                                        promotion={promotion}
                                                    />
                                                    {!promotion.running && (
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                setPendingDelete(
                                                                    promotion,
                                                                )
                                                            }
                                                            className="min-h-11 rounded-full text-red-600 hover:text-red-700 md:min-h-9 dark:border-slate-700 dark:bg-slate-900 dark:text-red-400 dark:hover:bg-slate-800 dark:hover:text-red-300"
                                                        >
                                                            <Trash2
                                                                className="size-3.5"
                                                                aria-hidden="true"
                                                            />
                                                            Delete
                                                        </Button>
                                                    )}
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </DragScrollContainer>
                        </div>

                        {/* Mobile cards */}
                        <ul className="flex flex-col gap-3 md:hidden">
                            {promotions.data.map((promotion) => (
                                <li
                                    key={promotion.id}
                                    className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                                >
                                    <div className="flex items-start gap-3">
                                        <PromotionThumb
                                            promotion={promotion}
                                        />
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate font-semibold text-slate-900 dark:text-slate-100">
                                                {promotion.title}
                                            </p>
                                            <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                                                {promotion.starts_at_formatted}{' '}
                                                → {promotion.ends_at_formatted}
                                            </p>
                                            <p className="mt-0.5 text-xs font-semibold text-slate-700 tabular-nums dark:text-slate-300">
                                                {promotion.discount_label ??
                                                    'No discount'}
                                            </p>
                                        </div>
                                        <StatusBadge promotion={promotion} />
                                    </div>

                                    <div className="mt-3">
                                        <EmailCell promotion={promotion} />
                                    </div>

                                    <div className="mt-3 flex flex-wrap gap-2">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            disabled={sendingTestFor !== null}
                                            onClick={() => sendTest(promotion)}
                                            className="min-h-11 flex-1 rounded-full dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                                        >
                                            <Send
                                                className="size-3.5"
                                                aria-hidden="true"
                                            />
                                            Send test
                                        </Button>
                                        <EditButton promotion={promotion} />
                                        {!promotion.running && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    setPendingDelete(promotion)
                                                }
                                                className="min-h-11 flex-1 rounded-full text-red-600 hover:text-red-700 dark:border-slate-700 dark:bg-slate-900 dark:text-red-400 dark:hover:bg-slate-800 dark:hover:text-red-300"
                                            >
                                                <Trash2
                                                    className="size-3.5"
                                                    aria-hidden="true"
                                                />
                                                Delete
                                            </Button>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>

                        {/* Pagination */}
                        {promotions.last_page > 1 && (
                            <nav
                                aria-label="Promotion list pages"
                                className="flex items-center justify-between gap-3"
                            >
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={promotions.current_page <= 1}
                                    onClick={() =>
                                        goToPage(promotions.current_page - 1)
                                    }
                                    className="min-h-11 rounded-full md:min-h-9 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                                >
                                    <ChevronLeft
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    Previous
                                </Button>
                                <p className="text-sm text-slate-500 tabular-nums dark:text-slate-400">
                                    Page {promotions.current_page} of{' '}
                                    {promotions.last_page} ·{' '}
                                    {promotions.total}{' '}
                                    {promotions.total === 1
                                        ? 'promotion'
                                        : 'promotions'}
                                </p>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={
                                        promotions.current_page >=
                                        promotions.last_page
                                    }
                                    onClick={() =>
                                        goToPage(promotions.current_page + 1)
                                    }
                                    className="min-h-11 rounded-full md:min-h-9 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                                >
                                    Next
                                    <ChevronRight
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </Button>
                            </nav>
                        )}
                    </>
                )}
            </div>

            {/* Delete confirmation: running promotions never get here. */}
            <Dialog
                open={pendingDelete !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPendingDelete(null);
                    }
                }}
            >
                <DialogContent className="border-slate-200 bg-white sm:max-w-md dark:border-slate-800 dark:bg-slate-900">
                    <DialogHeader>
                        <DialogTitle>Delete this promotion?</DialogTitle>
                        <DialogDescription className="text-left">
                            “{pendingDelete?.title}” will be deleted
                            permanently, including its banner. This cannot be
                            undone.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setPendingDelete(null)}
                            className="min-h-11 rounded-full dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800"
                        >
                            Keep promotion
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={() => {
                                if (pendingDelete === null) {
                                    return;
                                }
                                router.delete(
                                    `/admin/promotions/${pendingDelete.id}`,
                                    {
                                        onFinish: () => setPendingDelete(null),
                                    },
                                );
                            }}
                            className="min-h-11 rounded-full dark:bg-red-700 dark:hover:bg-red-600"
                        >
                            <Trash2 className="size-4" aria-hidden="true" />
                            Delete promotion
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
