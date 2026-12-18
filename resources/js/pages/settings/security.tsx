import { Form, Head } from '@inertiajs/react';
import { LockKeyhole } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import { store as confirmPassword } from '@/routes/password/confirm';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';

// oxfmt-ignore
type Props = {
    passwordRules: string;
    /** Whether the session lacks a recent password confirmation. */
    requiresConfirmation: boolean;
};

/**
 * Security settings. The page loads directly — the password confirmation
 * is a modal on this page (the client asked for a dialog, not a bounce to
 * the confirm-password screen). Confirming posts to Fortify's
 * confirm-password endpoint, which stores the session timestamp the
 * server itself checks; the update form stays hidden until then. The
 * real protection stays server-side: the update route always requires
 * the current password field.
 */
export default function Security(props: Props) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);
    // Server-driven: true only once this session has confirmed recently.
    const [confirmed, setConfirmed] = useState(!props.requiresConfirmation);

    // The confirm POST re-renders this page with fresh props; when the
    // server reports the session now holds a recent confirmation, the
    // modal closes no matter which code path noticed first.
    useEffect(() => {
        if (!props.requiresConfirmation) {
            setConfirmed(true);
        }
    }, [props.requiresConfirmation]);

    return (
        <>
            <Head title="Security settings">
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <h1 className="sr-only">Security settings</h1>

            <div className="space-y-6">
                <h2 className="text-base font-bold text-slate-900 dark:text-slate-100">
                    Update password
                </h2>

                {confirmed ? (
                    <Form
                        {...SecurityController.update.form()}
                        options={{
                            preserveScroll: true,
                        }}
                        resetOnError={[
                            'password',
                            'password_confirmation',
                            'current_password',
                        ]}
                        resetOnSuccess
                        onError={(errors) => {
                            if (errors.password) {
                                passwordInput.current?.focus();
                            }

                            if (errors.current_password) {
                                currentPasswordInput.current?.focus();
                            }
                        }}
                        className="space-y-6"
                    >
                        {({ errors, processing }) => (
                            <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900">
                                <div className="grid gap-4">
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="current_password">
                                            Current password
                                        </Label>

                                        <PasswordInput
                                            id="current_password"
                                            ref={currentPasswordInput}
                                            name="current_password"
                                            className="block w-full"
                                            autoComplete="current-password"
                                            placeholder="Current password"
                                        />

                                        <InputError
                                            message={errors.current_password}
                                        />
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="password">
                                            New password
                                        </Label>

                                        <PasswordInput
                                            id="password"
                                            ref={passwordInput}
                                            name="password"
                                            className="block w-full"
                                            autoComplete="new-password"
                                            placeholder="New password"
                                            passwordrules={props.passwordRules}
                                        />

                                        <InputError message={errors.password} />
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="password_confirmation">
                                            Confirm password
                                        </Label>

                                        <PasswordInput
                                            id="password_confirmation"
                                            name="password_confirmation"
                                            className="block w-full"
                                            autoComplete="new-password"
                                            placeholder="Confirm password"
                                            passwordrules={props.passwordRules}
                                        />

                                        <InputError
                                            message={errors.password_confirmation}
                                        />
                                    </div>
                                </div>

                                <Button
                                    disabled={processing}
                                    data-test="update-password-button"
                                    className="mt-6 h-10 rounded-full bg-slate-900 px-5 text-white hover:bg-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700"
                                >
                                    Save
                                </Button>
                            </section>
                        )}
                    </Form>
                ) : (
                    <section
                        aria-live="polite"
                        className="flex flex-col items-start gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:p-6 dark:border-slate-800 dark:bg-slate-900"
                    >
                        <span className="flex size-10 items-center justify-center rounded-xl bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                            <LockKeyhole className="size-5" aria-hidden="true" />
                        </span>
                        <p className="text-sm text-slate-600 dark:text-slate-400">
                            Confirm your password below to change it.
                        </p>
                    </section>
                )}
            </div>

            {/* Forced confirmation dialog: it stays open (controlled) until
                the password checks out. The X and the overlay cannot close
                it because `confirmed` is the only thing that changes. */}
            <Dialog open={!confirmed} onOpenChange={() => {}}>
                <DialogContent
                    className="max-h-[90dvh] overflow-y-auto border-slate-200 bg-white sm:max-w-md [&>button.absolute]:hidden dark:border-slate-800 dark:bg-slate-900"
                    onEscapeKeyDown={(event) => event.preventDefault()}
                    onInteractOutside={(event) => event.preventDefault()}
                    aria-describedby={undefined}
                >
                    <DialogHeader>
                        <DialogTitle className="text-slate-900 dark:text-slate-100">
                            Confirm your password
                        </DialogTitle>
                        <DialogDescription className="text-left text-slate-600 dark:text-slate-400">
                            This is a sensitive area. Enter your current
                            password to continue.
                        </DialogDescription>
                    </DialogHeader>

                    <Form
                        {...confirmPassword.form()}
                        options={{ preserveScroll: true }}
                        resetOnSuccess
                        onSuccess={() => setConfirmed(true)}
                        className="space-y-4"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="confirm-password-input">
                                        Current password
                                    </Label>

                                    <PasswordInput
                                        id="confirm-password-input"
                                        name="password"
                                        className="block w-full"
                                        autoComplete="current-password"
                                        placeholder="Current password"
                                        autoFocus
                                    />

                                    <InputError message={errors.password} />
                                </div>

                                <DialogFooter className="mt-2">
                                    <Button
                                        disabled={processing}
                                        data-test="confirm-password-button"
                                        className="h-10 w-full rounded-full bg-slate-900 px-5 text-white hover:bg-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700"
                                    >
                                        Confirm
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </>
    );
}

Security.layout = {
    breadcrumbs: [
        {
            title: 'Security settings',
            href: '/settings/security',
        },
    ],
};
