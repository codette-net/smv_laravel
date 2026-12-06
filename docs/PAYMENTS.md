# Payments and Stripe operations

SMV uses the provider-neutral Payment boundary from SMV-111. Automated tests default to the
deterministic Fake gateway and never contact Stripe. Production checkout uses hosted Stripe
Checkout; Stripe's verified webhook is the only authority that confirms payment.

## Configuration

Set these deployment variables without committing their values:

```dotenv
PAYMENT_GATEWAY=stripe
STRIPE_SECRET_KEY=sk_test_...
STRIPE_PUBLISHABLE_KEY=pk_test_...
STRIPE_WEBHOOK_SECRET=whsec_...
STRIPE_LIVE_MODE=false
STRIPE_TIMEOUT_SECONDS=20
STRIPE_CONNECT_TIMEOUT_SECONDS=10
STRIPE_MAX_NETWORK_RETRIES=2
```

Use matching `sk_test_`/`pk_test_` credentials with `STRIPE_LIVE_MODE=false` on local and
staging environments. Production requires matching live credentials and
`STRIPE_LIVE_MODE=true`. Missing credentials, an unspecified mode, or a mode/key mismatch fails
closed. The publishable key is reserved for possible client-side Stripe use; hosted Checkout is
currently created server-side with the secret key.

`PAYMENT_GATEWAY=fake` is the test/local deterministic option. Application production mode
always rejects the Fake gateway.

## Webhook setup

Configure one Stripe webhook endpoint per environment:

```text
POST https://<environment-host>/stripe/webhook
```

Subscribe to:

- `checkout.session.completed`
- `checkout.session.async_payment_succeeded`
- `checkout.session.async_payment_failed`
- `checkout.session.expired`
- `refund.created`
- `refund.updated`
- `refund.failed`

Copy that endpoint's signing secret into `STRIPE_WEBHOOK_SECRET`. The endpoint must remain
outside browser authentication and CSRF middleware; it authenticates the raw request body with
Stripe's `Stripe-Signature` header. Missing/invalid signatures are rejected, and full payloads,
credentials and signing secrets are never logged.

For local testing with Stripe CLI:

```powershell
stripe listen --forward-to http://smv.test/stripe/webhook
```

Use the `whsec_...` printed by the CLI only for that local listener. A browser redirect to a
success page is not proof of payment and does not change Order or Payment state.

Suggested local test sequence:

1. Create or reveal Stripe test-mode API keys in the Stripe Dashboard and place only the test
   secret/publishable values in the local `.env`.
2. Set `PAYMENT_GATEWAY=stripe`, `STRIPE_LIVE_MODE=false`, clear cached configuration when
   needed, and run Laravel on the host used in `APP_URL`.
3. Start the Stripe CLI listener above, copy its generated signing secret to
   `STRIPE_WEBHOOK_SECRET`, and restart/clear configuration if it was cached.
4. Submit a Standaard or Superior Vacancy, inspect the immutable Order summary, and enter hosted
   Checkout. Use Stripe's documented test card `4242 4242 4242 4242` with any future expiry/CVC
   for a success path; use Stripe's documented decline test cards for a failure path.
5. Confirm the browser return initially remains pending when its webhook has not arrived, then
   confirm the verified webhook transitions the Payment and Order to paid.
6. Use `stripe events resend <event-id>` to repeat a delivered event and verify the state and
   event ledger remain unchanged. Interrupt/expire a Checkout and verify retry creates or reuses
   only the eligible attempt.
7. Inspect the Order in Filament **Bestellingen** for status, amount, Checkout Session and
   PaymentIntent references. No staff control may mark a payment paid.

The exact CLI syntax and available test cards can change; follow the current official Stripe
CLI and testing documentation when performing release acceptance.

## Staging and production activation

Create a separate Stripe test-mode webhook destination for the staging HTTPS host, pointing to
`https://<staging-host>/stripe/webhook`. Give staging its own test API keys and its own endpoint
`whsec_...`; never reuse the local listener or production signing secret. Run successful,
declined, cancelled, delayed (where enabled), duplicate-delivery and amount/state inspection
checks before promotion.

Production activation requires a public HTTPS endpoint, matching live API keys,
`STRIPE_LIVE_MODE=true`, the production endpoint's distinct signing secret, and a successful
end-to-end payment/reconciliation rehearsal. This ticket does not register or deploy any Stripe
endpoint.

## Checkout and reconciliation behavior

Checkout derives all descriptions, quantity, net price, VAT and currency from immutable
OrderItem snapshots. Net and VAT are separate Stripe line items so the provider total exactly
matches `orders.total_cents`. Current Package prices are never re-read.

Each payment attempt has one application idempotency key. If session creation has an
indeterminate network failure, retrying reuses the same pending Payment and Stripe key. A stored
Checkout Session is reused instead of creating another session. Failed or expired attempts
remain auditable and may be followed by a new attempt.

Webhook reconciliation maps the stored Checkout Session reference to one Payment, then validates
test/live mode, internal Payment/Order references, amount and currency. Provider event IDs are
stored uniquely, so duplicate delivery is harmless. Out-of-order failure or expiry cannot
regress a paid Payment or Order; an authoritative delayed success can recover a failed attempt.

`ConfirmPayment` is also the authoritative fulfilment boundary for eligible placement products.
It reconciles Company-owned credits from the immutable OrderItem package type, placement
quantity, duration, package-priority and benefit snapshots in the same database transaction as
the paid transition. Repeated callbacks and confirmations reuse the unique OrderItem/grant
sequence rows. `php artisan placements:reconcile-paid-orders` performs the same idempotent
operation for operational recovery without replaying a Stripe webhook; legacy OrderItems that
lack the required entitlement snapshots fail closed and require review.

## Customer and staff surfaces

Authenticated purchasers can inspect only their own Orders at `/account/bestellingen`, open an
Order summary and retry eligible pending payment. Success and cancellation pages report the
persisted state. Cancellation of a Checkout page does not cancel the Order.

The role-aware `/account` overview is employer-first when the User owns a Company and remains
candidate-first otherwise. Order cards show reference, immutable package snapshot, linked Vacancy,
Dutch-formatted amount/currency, date and separate Order/Payment badges. Cancelled and refunded
states remain visible. A financially completed refund with an allocated or active credit adds a
separate placement-review warning rather than obscuring the successful refund.

Staff retain the existing Filament Order resource. The list action is labelled **Bekijken / acties**
so cancellation/refund controls are discoverable on the existing detail. It shows Payment status, provider, amount,
currency, Checkout Session reference, PaymentIntent reference and timestamps. It provides no
manual paid-state button.

## Cancellation and full refunds

Authorized super-administrators, administrators and editors can cancel an unpaid Order or
request a complete refund from the Filament Order view. Both actions require an internal
reason. The reason and safe provider diagnostics remain staff-only; customers see cancelled,
refund pending, refunded, failed or review wording in their private Order history.

Cancellation first records the operation and then checks the historical payment provider. An
open unpaid Stripe Checkout Session is expired before the Order becomes cancelled. A completed,
paid, processing or ambiguous Session leaves the Order payable state unchanged and flags review.
A later signed payment event can still mark a cancelled Order paid and grant its entitlement;
the cancellation record then requires staff reconciliation.

A full refund always uses the successful Payment's immutable amount/currency and PaymentIntent.
The durable operation idempotency key is reused after timeout, so retry cannot issue a second
refund. A Stripe response with `pending` remains pending; only an authoritative `succeeded`
Refund object from the API or signed webhook marks Payment and Order refunded. `refund.created`,
`refund.updated` and `refund.failed` share the existing webhook signature and event-deduplication
boundary. Out-of-order failure cannot regress succeeded.

Confirmed refunds reverse unused credits. Allocated or active credits become unavailable and
stop ranking but stay linked and require staff review; Vacancy publication and manual priority
are unchanged. Partial refunds, self-service, disputes, credit notes and automatic publication
changes are outside MVP.

### Manual placement review after a refund

There is no approved universal commercial outcome for an already allocated or active placement.
The review therefore remains open rather than offering a misleading one-click resolution:

1. Open Filament **Bestellingen** through **Bekijken / acties** and verify that the financial
   status is provider-confirmed **Terugbetaald**.
2. Review the operation ledger (operator, mandatory reason, provider reference/outcome) and the
   linked **Plaatsingsrecht** audit history.
3. Inspect the linked Vacancy and Company. Agree the commercial outcome with the responsible
   staff member before using existing authorized Vacancy administration for any manual lifecycle
   change.
4. Do not restore or renew the credit, republish the Vacancy, extend its dates, alter manual
   priority or change Payment state as an automatic consequence of the refund.

The placement credit deliberately remains **Controle vereist** because the current event model has
no approved resolved-review transition. A later ticket may add a reasoned, audited resolution once
the permitted outcomes and authorizations are approved.

For staging, add the three refund events to the test-mode webhook destination. Exercise an
unpaid cancellation, successful/pending/failed full refund, duplicate event delivery, retry
after an indeterminate response, unused-credit reversal and active-placement review. Compare
Order, Payment, operation and credit history before enabling live mode.

## Order and payment confirmations

Accepted `pending`/`pending_payment` Orders create one logical Order-confirmation intent from
their immutable OrderItem and tax snapshots. Draft Orders do not. `ConfirmPayment` creates one
logical payment-confirmation intent only after the Payment and Order are authoritative `paid`
and placement credits have been granted. Repeated gateway callbacks, delayed Stripe events and
reconciliation reuse the same `(Order, notification type)` record. Pending, failed, cancelled or
expired attempts never produce a paid confirmation.

The Dutch messages show Order reference, package/Vacancy snapshot, quantity, net/VAT/total,
payment state and private account links. Payment confirmation explains available, assigned and
active rights and explicitly does not promise publication or immediate Superior activation. It
is a payment confirmation, not a VAT invoice.

Optional operations copies use `SMV_OPERATIONS_BCC_ENABLED=true` and a valid
`SMV_OPERATIONS_EMAIL`. Missing/invalid configuration disables only the BCC; the customer path
continues. The same commercial message is BCC'd, so no second payment event exists. Verification,
password reset, Applications and security mail never use this setting.

Accepted internal Application notifications reuse the outbox delivery state and bounded
`commercial-mail` worker but are not commercial copies: neither applicant nor employer mail ever
receives operations BCC. Their logical identity is scoped to the Application, and mail failure
does not change Application acceptance. The table name remains historical; the explicit nullable
Application link avoids placing applicant details in Order/Vacancy columns.

### Vacancy and refund lifecycle confirmations

Manual employer Vacancies receive one submission confirmation when the owner submits a draft and
the canonical status becomes **In afwachting**. This message explicitly says the Vacancy is not
yet public. A separate publication confirmation is recorded only when the manual Vacancy and its
Company satisfy the existing public-visibility queries. A future `published_at`, filled/expired
record, inactive Company, imported Vacancy or ordinary edit does not qualify. The logical identity
is intentionally first-publication-only, so archiving and re-publishing does not resend mail.

Passage of time makes an already scheduled Vacancy visible through the public query without a
scheduler. There is currently no authoritative timed transition that can write an outbox row at
that instant; scheduled-publication email therefore remains a documented follow-up rather than an
unrelated scheduler added by this ticket. Company approval does invoke the visibility check.

Refund confirmation is recorded by `ReconcileRefund` only after authoritative provider success,
Order/Payment refund state and placement-credit consequences are durable. The message uses the
immutable operation amount/currency and provider payment reference. Reversed unused rights and
`requires_review` rights have different wording; neither is described as restored. Pending,
failed, requested and partial refunds remain silent. Partial refund processing itself is not an
approved SMV-117 capability.

Submission, publication and refund messages use the existing optional operations BCC. This is the
internal operational copy; SMV does not create a second staff-only paid-Order notification for the
same event.

### Stripe test-environment isolation

A test-mode Stripe account can send the same event ID to more than one independently configured
destination. Stripe CLI forwarding and a Dashboard webhook are separate deliveries with separate
signing secrets; receiving a locally created Checkout event at both URLs does not make its local
Order or Payment exist on staging. SMV therefore reconciles a Checkout Session only when the
receiving database contains its `provider_reference` and the amount, currency, mode,
`client_reference_id` and SMV metadata all match. A correctly signed cross-environment event is
deliberately rejected with HTTP 422 and does not create or update financial records.

Use one originating application per acceptance attempt:

1. For local testing, start Checkout from the local application and use `stripe listen
   --forward-to http://smv_laravel.test/stripe/webhook`. Configure the local application with the
   CLI listener's `whsec_...` secret, never the Dashboard endpoint secret.
2. For staging testing, start Checkout from the staging application so the staging database owns
   the Order, Payment and Checkout Session. Let the Stripe Dashboard test-mode destination deliver
   to `https://vacatures.marketing/stripe/webhook` using that destination's own signing secret.
3. Prefer separate Stripe test accounts for local and staging. When a shared test account is
   unavoidable, unrelated destinations may receive and safely reject each other's events; inspect
   the receiving application log by event ID before treating a 422 as a code regression.
4. Never copy a local Payment row, fabricate matching metadata or weaken reconciliation to make a
   cross-environment event pass. Retry the acceptance flow from the intended environment instead.

The public webhook response remains generic. The application log records only safe event/session
identifiers and a reconciliation category; it must not include customer data, secrets or raw
Stripe payloads.

### Controlled staging SMTP acceptance

1. Back up the staging database, deploy the reviewed migration/code and confirm HTTPS
   `APP_URL`, database queue, sender identity and test-mode Stripe webhook configuration.
2. Keep operations BCC disabled first. Purchase one placement with an authorized employer test
   address, run the scheduler/`commercial-mail` worker, and verify one pending-Order message and
   one post-webhook payment message in both HTML and plain text.
3. Check reference, snapshotted package/Vacancy, net/VAT/total, payment wording, account links,
   placement-right counts and the explicit non-invoice/publication caveats. Redeliver the same
   Stripe event and confirm no second logical outbox row or customer message is created.
4. Enable a controlled operations address, clear/rebuild config cache, repeat with a new Order
   and verify exactly one BCC of each commercial message. Disable BCC again and verify customer
   delivery continues. Never use a real customer or acceptance-fixture `.test` address.
5. Temporarily use an invalid staging SMTP credential, confirm the financial transition and
   credits remain successful while the outbox becomes retryable, restore SMTP and process the
   retry. Inspect `commercial-mail:status --failed` and `queue:failed`; do not expose credentials
   or raw provider payloads in evidence.
6. Submit one manual Vacancy and confirm the message says **In afwachting** and not published.
   Approve it for immediate public visibility and verify exactly one publication message with the
   public URL. Save it again and archive/re-publish it to confirm no duplicate logical message.
7. Complete one full test-mode refund with an unused credit and one with an allocated credit.
   Confirm the first describes withdrawal and the second describes manual review. Pending/failed
   refund attempts must not send customer confirmation.

Confirm SPF, DKIM and DMARC alignment and retain message IDs/timestamps as release evidence. A
transport timeout can leave receipt uncertain; do not claim strict exactly-once SMTP delivery.

## Deliberate boundary

An eligible paid Order grants placement credits but never publishes, features or approves a
Vacancy. A safely linked Vacancy receives one credit and remains in its existing draft/pending
review state; otherwise the credit remains available to its Company. The paid placement term
starts only when the Vacancy and Company first become publicly eligible. Refund/cancellation
outcomes follow the SMV-117 operation ledger and are never inferred from browser redirects or
arbitrary local Payment edits.

### Sales-assisted manual invoice agreements

SMV-123 exposes a separate staff-only **Handmatige plaatsingen** resource. Staff select an
existing employer Company, approved placement Package and quantity; current Package price, VAT,
currency, duration and benefits are snapshotted into normal Order/OrderItem records. The manual
channel has its own draft/invoice-issued/payment-recorded/cancelled status and an external invoice
reference. Invoice creation and legal accounting remain outside SMV.

An authorized staff member must register the invoice reference and confirm it was created/sent
before `ReleaseManualPlacementCredits` can grant rights. The operation is locked, idempotent and
audited on the existing placement-credit event (`manual_invoice` source), so one agreement cannot
grant twice. `Factuur openstaand` and `Plaatsingsrechten vrijgegeven` are independent. A second
authorized action may record one exact external payment in `manual_payments`; it never creates a
Stripe Payment, calls Stripe, changes Stripe OrderStatus or grants another credit. Draft/unreleased
agreements can be cancelled; released or paid records are retained and unsafe silent revocation is
blocked.

The role/permission synchronizer is idempotent and also repairs an existing database after deployment:

```text
php artisan db:seed --class=Database\Seeders\ManualPlacementPermissionSeeder
php artisan permission:cache-reset
```

Run these commands only after reviewing the target environment. They create or update the six
`manual_placements.*` permissions for the existing `super-admin`, `admin` and preparation-only
`editor` roles; they do not grant any permission to employer or candidate roles.

The same existing Vacancy allocation action can assign an available manual credit to a matching
manual draft. Moderation, Company approval, publication, activation, expiry and ranking remain
unchanged. Manual Orders are visible to the owning employer in existing account pages but do not
expose Checkout or payment-retry actions. Public invoice checkout, PDF generation, accounting
integration, partial payments and overdue collection are deferred.

#### Operational handoff

For Tim or Dylan, the controlling administrator path is:

1. Open **Dashboard → Handmatige plaatsingen**. The navigation badge and default **Te behandelen**
   filter show non-cancelled records that still need invoice, release or payment follow-up.
2. Sales creates the agreement from **Nieuwe handmatige plaatsing** and is redirected to
   `/dashboard/manual-placements/{order}`. The detail page is the controlling record, not the Stripe
   Order list.
3. A user with `manual_placements.issue_invoice` registers the external invoice reference and dates.
4. A user with `manual_placements.release_credits` explicitly releases the rights after the invoice
   exists. This does not mark the invoice paid.
5. A user with `manual_placements.record_payment` records the exact external payment when received.
   The workflow is complete only when payment is recorded and rights have been released.

Editors can prepare and allocate but see an instruction to hand the record to a permitted administrator
for invoice, release or payment actions. Employers never see this staff workflow.
