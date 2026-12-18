import SiteHead from '@/components/public/site-head';

/**
 * Placeholder legal page. The text below is marked for legal review and must
 * be replaced by a lawyer before going live.
 */
export default function Terms() {
    return (
        <div className="mx-auto max-w-2xl px-6 py-16">
            <SiteHead
                title="Terms and Conditions"
                description="The terms and conditions for ordering from this meal prep service: payments, deliveries, cancellations, refunds and allergies."
                canonicalPath="/terms"
                robots="index, follow"
            />

            <h1 className="text-3xl font-bold">Terms and Conditions</h1>

            <p className="mt-2 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
                ⚠️ Placeholder text — for legal review. Do not publish as-is.
            </p>

            <div className="mt-8 space-y-4 text-sm leading-relaxed text-muted-foreground">
                <p>
                    [Legal review required.] By using this website and placing
                    an order, you agree to these terms. This meal prep service
                    prepares and delivers food to addresses within our
                    delivery areas.
                </p>
                <p>
                    <strong>Orders and payment.</strong> [Placeholder.] Orders
                    are confirmed once payment is verified. We accept Cash on
                    Delivery, GCash and bank transfer.
                </p>
                <p>
                    <strong>Deliveries.</strong> [Placeholder.] Orders placed
                    before the daily cut-off start delivery the next day.
                    Subscriptions deliver on every day of the chosen plan,
                    skipping kitchen-closed dates.
                </p>
                <p>
                    <strong>Cancellations and refunds.</strong> [Placeholder.]
                    Contact us before the cut-off time to change or cancel an
                    upcoming delivery.
                </p>
                <p>
                    <strong>Allergies.</strong> [Placeholder.] Our kitchens
                    handle common allergens. Declare allergies when ordering —
                    we flag them on every delivery but cannot guarantee an
                    allergen-free environment.
                </p>
                <p>
                    <strong>Contact.</strong> [Placeholder.] Details are on the
                    Contact Us page of each storefront.
                </p>
            </div>
        </div>
    );
}
