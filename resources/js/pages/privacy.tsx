import SiteHead from '@/components/public/site-head';

/**
 * Placeholder legal page. The text below is marked for legal review and must
 * be replaced by a lawyer before going live.
 */
export default function Privacy() {
    return (
        <div className="mx-auto max-w-2xl px-6 py-16">
            <SiteHead
                title="Privacy Policy"
                description="What personal data this meal prep service collects, why, and your rights under the Data Privacy Act of 2012 (Republic Act No. 10173)."
                canonicalPath="/privacy"
                robots="index, follow"
            />

            <h1 className="text-3xl font-bold">Privacy Policy</h1>

            <p className="mt-2 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
                ⚠️ Placeholder text — for legal review under the Data Privacy
                Act of 2012 (Republic Act No. 10173). Do not publish as-is.
            </p>

            <div className="mt-8 space-y-4 text-sm leading-relaxed text-muted-foreground">
                <p>
                    [Legal review required.] This policy explains what personal
                    information we collect, why we collect it, and the rights
                    you have under the Data Privacy Act of 2012.
                </p>
                <p>
                    <strong>What we collect.</strong> [Placeholder.] Your name,
                    email address, phone number and delivery addresses, plus
                    order history and stated allergies, to prepare and deliver
                    your meals.
                </p>
                <p>
                    <strong>Promotional emails.</strong> [Placeholder.] We only
                    send promotions if you opt in during sign-up. Every promo
                    email includes an unsubscribe link, and unsubscribing stops
                    marketing emails without affecting your orders.
                </p>
                <p>
                    <strong>Your rights.</strong> [Placeholder.] You may access,
                    correct or request removal of your personal data by
                    contacting us through any storefront's Contact Us page.
                </p>
                <p>
                    <strong>Security.</strong> [Placeholder.] Payment proofs and
                    order details are stored securely and only visible to
                    authorized staff.
                </p>
            </div>
        </div>
    );
}
