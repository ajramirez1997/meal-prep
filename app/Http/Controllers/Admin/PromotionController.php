<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePromotionRequest;
use App\Mail\PromotionTestMail;
use App\Models\Promotion;
use App\Models\PromotionEmailSend;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Admin Promotions: CRUD for the announcement bars and hero promo blocks
 * (every promotion applies to all storefronts — they are style demos of
 * one business), plus the "email this promotion" opt-in switch. The
 * scheduled campaign job that actually mails opted-in subscribers is a
 * Phase 5 concern — here we only manage content, the queued stamp and the
 * test email to the admin.
 *
 * @phpstan-type PromotionRow array{
 *   id: int,
 *   title: string,
 *   description: string,
 *   banner_path: string|null,
 *   banner_url: string|null,
 *   discount_type: string,
 *   discount_value: float|null,
 *   discount_label: string|null,
 *   starts_at_formatted: string,
 *   ends_at_formatted: string,
 *   starts_at_local: string,
 *   ends_at_local: string,
 *   active: bool,
 *   email_enabled: bool,
 *   email_queued_at: bool,
 *   sent_count: int,
 *   failed_count: int,
 *   running: bool,
 *   status: string
 * }
 * @phpstan-type PromotionStats array{total: int, running: int, scheduled: int, ended: int}
 * @phpstan-type EmailCounts array{sent: int, failed: int}
 */
class PromotionController extends Controller
{
    /**
     * Promotions per page on the admin list.
     */
    private const PER_PAGE = 15;

    /**
     * Redirect status flags the index page turns into success/info banners.
     *
     * @var list<string>
     */
    private const REDIRECT_STATUSES = [
        'created', 'updated', 'deleted', 'delete_blocked', 'test_sent', 'test_failed', 'email_on', 'email_off',
    ];

    /**
     * The full promotion list, newest first, each row carrying its email
     * send counts and lifecycle status.
     */
    public function index(Request $request): Response
    {
        /** @var LengthAwarePaginator<int, Promotion> $promotions */
        $promotions = Promotion::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        /** @var list<int> $pageIds */
        $pageIds = $promotions->getCollection()
            ->map(fn (Promotion $promotion): int => (int) $promotion->getKey())
            ->values()
            ->all();

        $counts = $this->emailCounts($pageIds);

        $rows = $promotions->getCollection()
            ->map(fn (Promotion $promotion): array => $this->row(
                $promotion,
                $counts[(int) $promotion->getKey()] ?? ['sent' => 0, 'failed' => 0],
            ));

        /** @var LengthAwarePaginator<int, PromotionRow> $promotionPage */
        $promotionPage = new LengthAwarePaginator(
            $rows,
            $promotions->total(),
            $promotions->perPage(),
            $promotions->currentPage(),
            $promotions->getOptions(),
        );

        return Inertia::render('admin/promotions', [
            'promotions' => $promotionPage,
            'stats' => $this->stats(),
            'status' => $this->redirectStatus($request),
        ]);
    }

    /**
     * The "Add promotion" page.
     */
    public function create(): Response
    {
        return Inertia::render('admin/promotion-create');
    }

    /**
     * The edit page for one promotion.
     */
    public function edit(Promotion $promotion): Response
    {
        $counts = $this->emailCounts([(int) $promotion->getKey()]);

        return Inertia::render('admin/promotion-edit', [
            'promotion' => $this->row(
                $promotion,
                $counts[(int) $promotion->getKey()] ?? ['sent' => 0, 'failed' => 0],
            ),
        ]);
    }

    /**
     * Stores a new promotion with its optional banner (public disk,
     * promotions/). Creating the promotion with the email switch on counts
     * as turning it on: the queued stamp is set immediately.
     */
    public function store(StorePromotionRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $bannerPath = $request->hasFile('banner') ? $this->storeBanner($request) : null;
        $emailEnabled = $request->boolean('email_enabled');

        try {
            $promotion = Promotion::create([
                ...collect($validated)->except(['banner', 'remove_banner'])->all(),
                // Promotions are never scoped: null means every storefront.
                'storefronts' => null,
                'discount_type' => $validated['discount_type'],
                // A "none" discount never keeps a value around.
                'discount_value' => $validated['discount_type'] === 'none'
                    ? null
                    : ($validated['discount_value'] ?? null),
                'active' => $request->boolean('active'),
                'email_enabled' => $emailEnabled,
                'email_queued_at' => $emailEnabled ? now() : null,
                'banner_path' => $bannerPath,
            ]);
        } catch (Throwable $exception) {
            // The freshly uploaded file must not outlive a failed store.
            if ($bannerPath !== null) {
                Storage::disk('public')->delete($bannerPath);
            }

            throw $exception;
        }

        return redirect()
            ->route('admin.promotions.index', ['status' => 'created'])
            ->with('success', sprintf('“%s” was added.', $promotion->title));
    }

    /**
     * Updates a promotion; a new banner replaces the old file. The queued
     * stamp is only ever set (never moved or cleared): turning the email
     * switch on for the first time stamps now().
     */
    public function update(StorePromotionRequest $request, Promotion $promotion): RedirectResponse
    {
        $validated = $request->validated();
        $emailEnabled = $request->boolean('email_enabled');
        $oldBannerPath = $promotion->banner_path;

        $newBannerPath = $request->hasFile('banner')
            ? $this->storeBanner($request)
            : ($request->boolean('remove_banner') && $oldBannerPath !== null ? null : $oldBannerPath);

        try {
            $promotion->update([
                ...collect($validated)->except(['banner', 'remove_banner'])->all(),
                // Legacy scoped rows are widened to every storefront on save.
                'storefronts' => null,
                'discount_type' => $validated['discount_type'],
                'discount_value' => $validated['discount_type'] === 'none'
                    ? null
                    : ($validated['discount_value'] ?? null),
                'active' => $request->boolean('active'),
                'email_enabled' => $emailEnabled,
                'email_queued_at' => $emailEnabled && $promotion->email_queued_at === null
                    ? now()
                    : $promotion->email_queued_at,
                'banner_path' => $newBannerPath,
            ]);
        } catch (Throwable $exception) {
            if ($newBannerPath !== null && $newBannerPath !== $oldBannerPath) {
                Storage::disk('public')->delete($newBannerPath);
            }

            throw $exception;
        }

        if ($newBannerPath !== $oldBannerPath && $oldBannerPath !== null) {
            Storage::disk('public')->delete($oldBannerPath);
        }

        return redirect()
            ->route('admin.promotions.index', ['status' => 'updated'])
            ->with('success', sprintf('“%s” was updated.', $promotion->title));
    }

    /**
     * A running promotion can only be deactivated (its content is live on
     * the storefronts); anything else deletes cleanly, banner included.
     */
    public function destroy(Promotion $promotion): RedirectResponse
    {
        if ($this->isRunning($promotion)) {
            return redirect()
                ->route('admin.promotions.index', ['status' => 'delete_blocked'])
                ->with('success', sprintf('“%s” is running — deactivate it instead of deleting.', $promotion->title));
        }

        if ($promotion->banner_path !== null) {
            Storage::disk('public')->delete($promotion->banner_path);
        }

        $promotion->delete();

        return redirect()
            ->route('admin.promotions.index', ['status' => 'deleted'])
            ->with('success', sprintf('“%s” was deleted.', $promotion->title));
    }

    /**
     * Sends a one-off test email for this promotion to the authenticated
     * admin. Never queued, never sent to customers — the outcome is
     * reported through the redirect status flag either way.
     */
    public function sendTest(Request $request, Promotion $promotion): RedirectResponse
    {
        try {
            Mail::to($request->user())->send(new PromotionTestMail($promotion));
        } catch (Throwable) {
            return redirect()
                ->route('admin.promotions.index', ['status' => 'test_failed'])
                ->with('success', sprintf('The test email for “%s” could not be sent.', $promotion->title));
        }

        return redirect()
            ->route('admin.promotions.index', ['status' => 'test_sent'])
            ->with('success', sprintf('A test email for “%s” was sent to you.', $promotion->title));
    }

    /**
     * Flips the "email this promotion" switch. Turning it on stamps
     * email_queued_at once — Phase 5's scheduler picks that stamp up and
     * mails verified opted-in subscribers when the promotion starts.
     */
    public function toggleEmail(Request $request, Promotion $promotion): RedirectResponse
    {
        $enable = ! $promotion->email_enabled;

        $promotion->update([
            'email_enabled' => $enable,
            'email_queued_at' => $enable && $promotion->email_queued_at === null
                ? now()
                : $promotion->email_queued_at,
        ]);

        return redirect()
            ->route('admin.promotions.index', ['status' => $enable ? 'email_on' : 'email_off'])
            ->with('success', $enable
                ? sprintf('“%s” is queued: subscribers receive this once the promotion starts.', $promotion->title)
                : sprintf('“%s” will not be emailed to subscribers.', $promotion->title));
    }

    /**
     * Sent/failed email send counts for the given promotions, keyed by
     * promotion id. Rows only exist once Phase 5's campaign job runs —
     * until then every promotion reports zero for both.
     *
     * @param  list<int>  $promotionIds
     * @return array<int, EmailCounts>
     */
    private function emailCounts(array $promotionIds): array
    {
        if ($promotionIds === []) {
            return [];
        }

        $sent = PromotionEmailSend::query()
            ->whereIn('promotion_id', $promotionIds)
            ->where('status', 'sent')
            ->groupBy('promotion_id')
            ->selectRaw('promotion_id, count(*) as total')
            ->pluck('total', 'promotion_id');

        $failed = PromotionEmailSend::query()
            ->whereIn('promotion_id', $promotionIds)
            ->where('status', 'failed')
            ->groupBy('promotion_id')
            ->selectRaw('promotion_id, count(*) as total')
            ->pluck('total', 'promotion_id');

        $counts = [];

        foreach ($promotionIds as $promotionId) {
            $counts[$promotionId] = [
                'sent' => (int) ($sent[$promotionId] ?? 0),
                'failed' => (int) ($failed[$promotionId] ?? 0),
            ];
        }

        return $counts;
    }

    /**
     * The admin shape for one promotion: display-formatted dates, the
     * datetime-local values for the form, email counts and the lifecycle
     * status.
     *
     * @param  EmailCounts  $counts
     * @return PromotionRow
     */
    private function row(Promotion $promotion, array $counts): array
    {
        return [
            'id' => (int) $promotion->getKey(),
            'title' => $promotion->title,
            'description' => $promotion->description,
            'banner_path' => $promotion->banner_path,
            'banner_url' => $promotion->banner_path === null
                ? null
                : Storage::disk('public')->url($promotion->banner_path),
            'discount_type' => $promotion->discount_type,
            'discount_value' => $promotion->discount_value === null
                ? null
                : (float) $promotion->discount_value,
            'discount_label' => $this->discountLabel($promotion),
            'starts_at_formatted' => $promotion->starts_at->format('M j, Y g:i A'),
            'ends_at_formatted' => $promotion->ends_at->format('M j, Y g:i A'),
            'starts_at_local' => $promotion->starts_at->format('Y-m-d\TH:i'),
            'ends_at_local' => $promotion->ends_at->format('Y-m-d\TH:i'),
            'active' => $promotion->active,
            'email_enabled' => $promotion->email_enabled,
            'email_queued_at' => $promotion->email_queued_at !== null,
            'sent_count' => $counts['sent'],
            'failed_count' => $counts['failed'],
            'running' => $this->isRunning($promotion),
            'status' => $this->status($promotion),
        ];
    }

    /**
     * Whole-table counts for the stat chips, unaffected by pagination.
     *
     * @return PromotionStats
     */
    private function stats(): array
    {
        $now = now();

        return [
            'total' => Promotion::query()->count(),
            'running' => Promotion::query()
                ->where('active', true)
                ->where('starts_at', '<=', $now)
                ->where('ends_at', '>=', $now)
                ->count(),
            'scheduled' => Promotion::query()
                ->where('active', true)
                ->where('starts_at', '>', $now)
                ->count(),
            'ended' => Promotion::query()
                ->where('ends_at', '<', $now)
                ->count(),
        ];
    }

    /**
     * Whether the promotion is live right now: active and inside its
     * window. Running promotions cannot be deleted, only deactivated.
     */
    private function isRunning(Promotion $promotion): bool
    {
        $now = now();

        return $promotion->active
            && $promotion->starts_at->lessThanOrEqualTo($now)
            && $promotion->ends_at->greaterThanOrEqualTo($now);
    }

    /**
     * The lifecycle badge status: Running / Scheduled / Ended / Inactive.
     * A window that has passed reads "Ended" whether or not the promotion
     * is still switched on; only a future or mid-window promotion that is
     * switched off reads "Inactive".
     */
    private function status(Promotion $promotion): string
    {
        if ($this->isRunning($promotion)) {
            return 'running';
        }

        if ($promotion->ends_at->isPast()) {
            return 'ended';
        }

        if ($promotion->active && $promotion->starts_at->isFuture()) {
            return 'scheduled';
        }

        return 'inactive';
    }

    /**
     * The compact discount display ("15%" / "₱100"), or null when the
     * promotion carries no discount.
     */
    private function discountLabel(Promotion $promotion): ?string
    {
        if ($promotion->discount_value === null) {
            return null;
        }

        if ($promotion->discount_type === 'percent') {
            $percent = rtrim(rtrim(number_format((float) $promotion->discount_value, 2, '.', ''), '0'), '.');

            return $percent.'%';
        }

        if ($promotion->discount_type === 'fixed') {
            $amount = rtrim(rtrim(number_format((float) $promotion->discount_value, 2, '.', ''), '0'), '.');

            return '₱'.$amount;
        }

        return null;
    }

    /**
     * The redirect status flag for the success/info banner, null when
     * absent or unknown.
     */
    private function redirectStatus(Request $request): ?string
    {
        $status = $request->query('status');

        return is_string($status) && in_array($status, self::REDIRECT_STATUSES, true) ? $status : null;
    }

    /**
     * Stores the uploaded banner on the public disk under promotions/ with
     * a slug-based, collision-safe name.
     *
     * @throws Throwable
     */
    private function storeBanner(StorePromotionRequest $request): string
    {
        $file = $request->file('banner');

        abort_if($file === null, 422);

        // Validation already restricted the upload to these mime types.
        $extension = match ($file->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        $original = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $base = $original !== '' ? Str::slug($original) : '';

        if ($base === '') {
            $base = 'promotion';
        }

        $filename = $base.'-'.Str::lower(Str::random(8)).'.'.$extension;

        $path = $file->storeAs('promotions', $filename, 'public');

        if ($path === false) {
            throw new \RuntimeException('The promotion banner could not be stored.');
        }

        return $path;
    }
}
