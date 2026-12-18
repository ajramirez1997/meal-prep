<?php

use App\Http\Controllers\MessengerWebhookController;
use Illuminate\Support\Facades\Route;

// Messenger Platform webhook for the client's Facebook Page. The "api"
// middleware group (wired in bootstrap/app.php) keeps these routes outside
// the web group: no session, no cookies, no CSRF — Meta's servers are the
// only caller. GET answers Meta's one-off verification handshake
// (hub_challenge echoed when hub_verify_token matches); POST receives
// message and postback events after the controller verifies
// X-Hub-Signature-256 over the raw body. Throttled to 60 requests per
// minute per IP; every valid delivery is answered with 200 because Meta
// retries on non-200 responses.
Route::prefix('messenger')->middleware('throttle:60,1')->group(function (): void {
    Route::get('/webhook', [MessengerWebhookController::class, 'verify']);
    Route::post('/webhook', [MessengerWebhookController::class, 'receive']);
});
