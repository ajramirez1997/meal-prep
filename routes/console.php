<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Promotion announcement emails (Phase 5): every five minutes, mail any
// running promotion with the "email this promotion" switch on to verified,
// opted-in customers. The command is idempotent — a promotion is only
// processed while it has zero promotion_email_sends rows — so this tight
// cadence can never mail anyone twice, and the queue worker setting below
// is not needed for it (sends happen synchronously inside the command).
Schedule::command('promotions:send-emails')->everyFiveMinutes();

// Chat relay log: exchanged chat messages are kept for 7 days only. Daily
// the prune command deletes older messages plus the conversations that
// stayed empty past the window (see PruneChatMessagesCommand).
Schedule::command('prune-chat-messages')->daily();
