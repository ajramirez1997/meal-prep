<?php

namespace App\Mail;

use App\Models\Promotion;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/**
 * The customer-facing promotion announcement: one campaign email per
 * verified, opted-in subscriber, sent by the promotions:send-emails
 * command when a promotion with the "email this promotion" switch on
 * starts running. Carries a signed, 30-day unsubscribe link — the only
 * authorization the unsubscribe page needs, since the reader is usually
 * logged out (or on a phone) when they click it.
 *
 * Sent synchronously by the command so each send can be recorded as
 * sent or failed in promotion_email_sends. To move it onto the queue,
 * implement ShouldQueue here and dispatch from the command instead.
 */
class PromotionAnnouncementMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(public Promotion $promotion, public User $user) {}

    /**
     * Get the message envelope. Sent from the default configured sender;
     * the subject is the promotion title, as the customer would see it
     * on the storefront.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->promotion->title,
        );
    }

    /**
     * Get the message content: a small inline-HTML layout (no blade view)
     * that reads well on a phone.
     */
    public function content(): Content
    {
        return new Content(
            htmlString: $this->body(),
        );
    }

    /**
     * The signed unsubscribe URL, valid for 30 days from send time.
     */
    private function unsubscribeUrl(): string
    {
        return URL::temporarySignedRoute('unsubscribe', now()->addDays(30), [
            'user' => $this->user->getKey(),
        ]);
    }

    /**
     * The escaped promotion details as minimal, mobile-friendly HTML with
     * the greeting and the unsubscribe footer.
     */
    private function body(): string
    {
        $greeting = e('Hi '.$this->user->name.',');
        $title = e($this->promotion->title);
        $description = e($this->promotion->description);
        $window = e($this->promotion->starts_at->format('M j, Y g:i A')
            .' to '.$this->promotion->ends_at->format('M j, Y g:i A'));

        $label = $this->discountLabel();
        $discountLine = $label === null
            ? ''
            : '<p style="margin:0 0 16px;font-size:18px;font-weight:700;color:#4338ca;">'
                .e($label).'</p>';

        $unsubscribeUrl = e($this->unsubscribeUrl());

        return '<!DOCTYPE html>'
            .'<html><body style="margin:0;padding:24px;background:#f8fafc;'
            .'font-family:Arial,Helvetica,sans-serif;color:#0f172a;">'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0"'
            .' style="max-width:520px;margin:0 auto;background:#ffffff;'
            .'border-radius:12px;border:1px solid #e2e8f0;"><tr><td style="padding:24px;">'
            .'<p style="margin:0 0 16px;font-size:16px;color:#0f172a;">'.$greeting.'</p>'
            .'<p style="margin:0 0 16px;font-size:12px;font-weight:700;'
            .'letter-spacing:0.08em;text-transform:uppercase;color:#64748b;">'
            .'A promotion for you</p>'
            .'<h1 style="margin:0 0 12px;font-size:24px;line-height:1.25;">'.$title.'</h1>'
            .$discountLine
            .'<p style="margin:0 0 16px;font-size:16px;line-height:1.6;color:#334155;">'
            .$description.'</p>'
            .'<p style="margin:0 0 24px;font-size:14px;color:#64748b;">Runs: '.$window.'</p>'
            .'<hr style="margin:0 0 16px;border:none;border-top:1px solid #e2e8f0;">'
            .'<p style="margin:0;font-size:12px;line-height:1.6;color:#64748b;">'
            .'You are receiving this because you opted in to promotional emails. '
            .'<a href="'.$unsubscribeUrl.'" style="color:#4338ca;">Unsubscribe</a></p>'
            .'</td></tr></table></body></html>';
    }

    /**
     * The discount line for the email ("15% off" / "₱100.00 off"), or null
     * when the promotion carries no discount.
     */
    private function discountLabel(): ?string
    {
        if ($this->promotion->discount_type === 'percent' && $this->promotion->discount_value !== null) {
            $percent = rtrim(rtrim(number_format((float) $this->promotion->discount_value, 2, '.', ''), '0'), '.');

            return $percent.'% off';
        }

        if ($this->promotion->discount_type === 'fixed' && $this->promotion->discount_value !== null) {
            return '₱'.number_format((float) $this->promotion->discount_value, 2).' off';
        }

        return null;
    }
}
