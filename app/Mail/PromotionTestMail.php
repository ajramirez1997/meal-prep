<?php

namespace App\Mail;

use App\Models\Promotion;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The "send test email" message for a promotion, delivered to the
 * authenticated admin only. It renders the same content the storefront
 * promotion block carries (title, description, discount and run window)
 * so the admin can preview what subscribers would receive.
 *
 * The customer-facing scheduled campaign mail is a Phase 5 concern; this
 * mailable never touches subscribers.
 */
class PromotionTestMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(public Promotion $promotion) {}

    /**
     * Get the message envelope. Sent from the default configured sender;
     * the [TEST] prefix keeps it unmistakable in a real inbox.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '[TEST] '.$this->promotion->title,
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
     * The escaped promotion details as minimal, mobile-friendly HTML.
     */
    private function body(): string
    {
        $title = e($this->promotion->title);
        $description = e($this->promotion->description);
        $window = e($this->promotion->starts_at->format('M j, Y g:i A')
            .' to '.$this->promotion->ends_at->format('M j, Y g:i A'));

        $label = $this->discountLabel();
        $discountLine = $label === null
            ? ''
            : '<p style="margin:0 0 16px;font-size:18px;font-weight:700;color:#4338ca;">'
                .e($label).'</p>';

        return '<!DOCTYPE html>'
            .'<html><body style="margin:0;padding:24px;background:#f8fafc;'
            .'font-family:Arial,Helvetica,sans-serif;color:#0f172a;">'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0"'
            .' style="max-width:520px;margin:0 auto;background:#ffffff;'
            .'border-radius:12px;border:1px solid #e2e8f0;"><tr><td style="padding:24px;">'
            .'<p style="margin:0 0 16px;font-size:12px;font-weight:700;'
            .'letter-spacing:0.08em;text-transform:uppercase;color:#64748b;">'
            .'Test email &mdash; promotion preview</p>'
            .'<h1 style="margin:0 0 12px;font-size:24px;line-height:1.25;">'.$title.'</h1>'
            .$discountLine
            .'<p style="margin:0 0 16px;font-size:16px;line-height:1.6;color:#334155;">'
            .$description.'</p>'
            .'<p style="margin:0;font-size:14px;color:#64748b;">Runs: '.$window.'</p>'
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
