import { Form } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useSite } from '@/hooks/use-site';
import { cn } from '@/lib/utils';

type Props = {
    /** True after a submission was accepted (or silently trapped). */
    sent: boolean;
};

/** Client mirror of the server's message cap. */
const MESSAGE_MAX = 500;

/** Error text partner shade for dark storefronts (see app.css site-dark). */
const FIELD_ERROR_CLASS = 'site-dark:text-red-400';

/**
 * The storefront contact form, posted with Inertia <Form> to the current
 * site's /contact route. Includes a hidden honeypot field that real users
 * never see; the server silently discards submissions that fill it.
 */
export default function ContactForm({ sent }: Props) {
    const site = useSite();
    const [messageLength, setMessageLength] = useState(0);

    // The form resets on success — keep the counter in step.
    useEffect(() => {
        if (sent) {
            setMessageLength(0);
        }
    }, [sent]);

    return (
        <div className="rounded-2xl bg-site-surface p-4 shadow-sm md:p-5">
            {sent && (
                <div
                    role="status"
                    className="mb-6 flex items-start gap-3 rounded-xl border border-green-200 bg-green-50 p-4"
                >
                    <CheckCircle2
                        className="mt-0.5 size-5 shrink-0 text-green-600"
                        aria-hidden="true"
                    />
                    <div>
                        <p className="text-sm font-bold text-green-800">Message sent!</p>
                        <p className="mt-0.5 text-sm leading-relaxed text-green-700">
                            Thanks for reaching out — the {site.name} team will get back to
                            you soon.
                        </p>
                    </div>
                </div>
            )}

            <h2 className="font-site-display text-lg font-bold text-site-text md:text-xl">
                Send us a message
            </h2>

            {/* Site routes are unnamed and prefixed, so build the action from
                the resolved site: posting from /onyx hits /onyx/contact. */}
            <Form
                action={`/${site.path}/contact`}
                method="post"
                resetOnSuccess
                className="mt-4 grid gap-3.5"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-1.5">
                            <Label htmlFor="contact-name">Name</Label>
                            {/* text-base at every breakpoint: iOS zooms inputs under 16px. */}
                            <Input
                                id="contact-name"
                                name="name"
                                type="text"
                                required
                                autoComplete="name"
                                placeholder="Juan Dela Cruz"
                                className="h-11 text-base md:text-base"
                            />
                            <InputError
                                message={errors.name}
                                className={FIELD_ERROR_CLASS}
                            />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="contact-email">Email</Label>
                            <Input
                                id="contact-email"
                                name="email"
                                type="email"
                                required
                                autoComplete="email"
                                inputMode="email"
                                placeholder="you@example.com"
                                className="h-11 text-base md:text-base"
                            />
                            <InputError
                                message={errors.email}
                                className={FIELD_ERROR_CLASS}
                            />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="contact-phone">
                                Phone{' '}
                                <span className="font-normal text-site-muted">
                                    (optional)
                                </span>
                            </Label>
                            <Input
                                id="contact-phone"
                                name="phone"
                                type="tel"
                                autoComplete="tel"
                                inputMode="tel"
                                placeholder="+63 917 000 0000"
                                className="h-11 text-base md:text-base"
                            />
                            <InputError
                                message={errors.phone}
                                className={FIELD_ERROR_CLASS}
                            />
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="contact-message">Message</Label>
                            <textarea
                                id="contact-message"
                                name="message"
                                required
                                rows={3}
                                minLength={10}
                                maxLength={MESSAGE_MAX}
                                placeholder="How can we help?"
                                onInput={(event) =>
                                    setMessageLength(
                                        event.currentTarget.value.length,
                                    )
                                }
                                className="border-input placeholder:text-muted-foreground flex min-h-11 w-full rounded-md border bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none md:text-base"
                            />
                            <div className="flex items-center justify-end gap-2">
                                <p
                                    className={cn(
                                        'text-xs tabular-nums',
                                        messageLength >= MESSAGE_MAX
                                            ? 'font-bold text-red-600 site-dark:text-red-400'
                                            : messageLength >= MESSAGE_MAX - 50
                                                ? 'font-semibold text-amber-600 site-dark:text-amber-400'
                                                : 'text-site-muted',
                                    )}
                                >
                                    {messageLength} / {MESSAGE_MAX}
                                </p>
                            </div>
                            <InputError
                                message={errors.message}
                                className={FIELD_ERROR_CLASS}
                            />
                        </div>

                        {/* Honeypot: hidden and non-focusable, so real users
                            never fill it while naive bots do. */}
                        <div aria-hidden="true" className="hidden">
                            <Label htmlFor="contact-website">Website</Label>
                            <Input
                                id="contact-website"
                                name="website"
                                type="text"
                                tabIndex={-1}
                                autoComplete="off"
                            />
                        </div>

                        <button
                            type="submit"
                            disabled={processing}
                            className="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full bg-site-accent px-6 text-sm font-bold text-site-on-accent transition-colors hover:bg-site-accent-strong disabled:pointer-events-none disabled:opacity-50 md:text-base"
                        >
                            {processing && <Spinner className="size-4" aria-hidden="true" />}
                            Send message
                        </button>
                    </>
                )}
            </Form>
        </div>
    );
}
