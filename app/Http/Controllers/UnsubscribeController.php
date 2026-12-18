<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Unsubscribe landing page for the signed link at the bottom of every
 * promotion announcement email. Deliberately NO auth middleware: the link
 * is opened from an email client, usually on a phone and often while
 * logged out. The signature IS the authorization — the URL is generated
 * with a 30-day lifetime at send time and validated here on every visit.
 *
 * A tampered or expired signature renders the same page in its
 * "link expired" state and changes nothing; a valid one clears the
 * user's marketing consent (marketing_opt_in_at) immediately.
 */
class UnsubscribeController extends Controller
{
    /**
     * Opts the user out of marketing emails and confirms on the page, or
     * reports an invalid link on the same page. Repeat visits with the
     * same link are safe: the second visit reports "already unsubscribed"
     * and re-clearing the null consent is a no-op.
     */
    public function show(Request $request, User $user): Response
    {
        if (! $request->hasValidSignature()) {
            return Inertia::render('unsubscribe', ['state' => 'expired']);
        }

        $alreadyUnsubscribed = ! $user->hasOptedInToMarketing();

        $user->update(['marketing_opt_in_at' => null]);

        return Inertia::render('unsubscribe', [
            'state' => $alreadyUnsubscribed ? 'already-unsubscribed' : 'unsubscribed',
        ]);
    }
}
