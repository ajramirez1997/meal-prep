<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Mail\PromotionAnnouncementMail;
use App\Models\Promotion;
use App\Models\PromotionEmailSend;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends the announcement email for every promotion that is running with
 * the "email this promotion" switch on, once, to verified customers who
 * opted in to marketing.
 *
 * Idempotent by design: a promotion is only processed while it has ZERO
 * promotion_email_sends rows, and each subscriber row is created through
 * firstOrCreate against the unique (promotion_id, user_id) constraint —
 * so re-running (or the scheduler racing itself) can never mail anyone
 * twice. Subscribers who opted out, are unverified, or unsubscribed via
 * the email link are never selected. Promotions that ended before their
 * email went out are skipped with a log line and no send rows.
 *
 * Sends synchronously so each attempt can be recorded as sent or failed;
 * with a storefront-sized subscriber list this finishes in seconds. To
 * scale up, implement ShouldQueue on PromotionAnnouncementMail and
 * dispatch from here instead — the sent/failed bookkeeping stays.
 */
class SendPromotionEmailsCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'promotions:send-emails';

    /**
     * The console command description.
     */
    protected $description = 'Send each running promotion with emailing enabled, once, to verified opted-in customers';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        // Promotions whose window closed before the campaign could run:
        // reported for visibility, never mailed, and no rows are created
        // so re-enabling a fresh run stays possible for the admin.
        $ended = Promotion::query()
            ->where('active', true)
            ->where('email_enabled', true)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '<', now())
            ->whereDoesntHave('emailSends')
            ->pluck('title');

        foreach ($ended as $title) {
            $this->line(sprintf('Skipped "%s" — the promotion ended before its email went out.', $title));
        }

        $promotions = Promotion::query()
            ->where('active', true)
            ->where('email_enabled', true)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now())
            ->whereDoesntHave('emailSends')
            ->orderBy('starts_at')
            ->get();

        if ($promotions->isEmpty()) {
            $this->info('No promotions are waiting for their announcement email.');

            return self::SUCCESS;
        }

        foreach ($promotions as $promotion) {
            $this->sendCampaign($promotion);
        }

        return self::SUCCESS;
    }

    /**
     * Runs one promotion's campaign: one email per eligible subscriber,
     * each attempt recorded in promotion_email_sends as sent or failed.
     */
    private function sendCampaign(Promotion $promotion): void
    {
        $this->info(sprintf('Processing "%s"...', $promotion->title));

        $subscribers = User::query()
            ->where('role', UserRole::Customer)
            ->whereNotNull('email_verified_at')
            ->whereNotNull('marketing_opt_in_at')
            ->orderBy('id')
            ->get();

        $sent = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($subscribers as $user) {
            // The unique (promotion_id, user_id) index dedupes: an existing
            // row means this subscriber was already handled by a previous
            // or concurrent run and must not be mailed twice.
            $send = PromotionEmailSend::query()->firstOrCreate(
                ['promotion_id' => $promotion->getKey(), 'user_id' => $user->getKey()],
                ['status' => 'queued'],
            );

            if (! $send->wasRecentlyCreated) {
                $skipped++;

                continue;
            }

            try {
                Mail::to($user->email)->send(new PromotionAnnouncementMail($promotion, $user));
                $send->update(['status' => 'sent', 'sent_at' => now(), 'failure_reason' => null]);
                $sent++;
            } catch (Throwable $exception) {
                $send->update([
                    'status' => 'failed',
                    'failure_reason' => mb_substr($exception->getMessage(), 0, 250),
                ]);
                $failed++;
            }
        }

        $this->info(sprintf(
            'Sent %d, failed %d%s.',
            $sent,
            $failed,
            $skipped > 0 ? sprintf(', skipped %d (already handled)', $skipped) : '',
        ));
    }
}
