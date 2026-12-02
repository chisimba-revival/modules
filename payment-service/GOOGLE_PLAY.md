# Google Play subscription integration

Google Play owns checkout and prices. `googleplayservice` verifies subscription
receipts against `purchases.subscriptionsv2.get`, then uses Entitlement Service
for access. Consumers supply a trusted package/product/base-plan mapping and
resource descriptor. Never pass these mappings from a purchase request.

## Server configuration

Update Payment Service (1.038) and the consuming module through Module Catalogue.
The registered `tbl_payment_google_play` table stores encrypted purchase tokens,
account ownership, verified status, coverage and the current grant reference.
Existing payment providers and manual/lifetime grants remain unchanged.

Provide these to both the web runtime and reconciliation worker:

- `GOOGLE_PLAY_SERVICE_ACCOUNT_FILE`: absolute path to a private, read-only
  mounted Google service-account JSON file outside the document root.
- `GOOGLE_PLAY_STORAGE_KEY`: base64-encoded 32 random bytes, kept in private
  deployment configuration. It encrypts stored receipts and binds obfuscated
  account identifiers. Back it up securely; do not regenerate it during deploys.

Enable the Android Publisher API and grant the service account the minimum Play
Console permissions needed to read purchases/subscriptions and acknowledge them.
Keep credentials out of source control, APKs and logs. The client uses fixed Google
HTTPS endpoints, verifies TLS and refuses redirects. Secret JSON `token_uri`
values cannot redirect credential delivery.

Run `php packages/payment-service/scripts/reconcile_google_play.php 50` every
minute under the deployment's shared release lock. New acknowledgements retry
promptly; verified subscriptions are normally rechecked every six hours, and more frequently near the recorded expiry. The
app also verifies owned purchases on resume and Restore purchases. Revocation
can therefore lag until the next online check; an offline device retains its
previously verified access until its bounded lease expires. This first version
uses polling, not an RTDN webhook. Test accelerated subscriptions by explicitly
restoring/refreshing between state changes, or making stored receipts due in a
disposable test environment. RTDN can later schedule immediate verification;
notification contents must never grant access directly.

## Verification rules

- Package and product come from the consumer; the base plan and obfuscated
  account identifier must match Google's response exactly. Missing account
  binding, a different account, product or unknown state fails closed.
- Active and grace-period subscriptions grant access through their verified
  expiry. Cancellation keeps already-paid coverage. Hold, pause, expiry and
  pending purchases do not grant access. No dates/prices supplied by the app
  are trusted.
- Each receipt is serialised in a dbTable transaction. Renewals replace only its
  own grant; linked purchase tokens revoke the old receipt's grant. Replays do
  not create duplicate access. Independent grants remain untouched.
- Acknowledgement follows the durable entitlement commit. A failed acknowledgement
  is retried; native clients never acknowledge or grant access themselves.
- An invalid or unavailable Google response cannot overwrite a verified grant.
  Entitlement expiry still applies during outages. Terminal expired receipts are
  not polled forever; an explicit verified restore can check them again.

## Validation

`grassguide/tests/play_billing.php` exercises this shared service through the
real-PDO grass fixture, using synthetic Google responses and real entitlement
transactions. Coverage includes account/product mismatch, pending/hold/expiry,
renewal/replay/replacement, rollback and acknowledgement recovery. This does not
replace a licence-tester purchase on Google Play after credentials are configured.

References:
- https://developer.android.com/google/play/billing/integrate
- https://developer.android.com/google/play/billing/lifecycle/subscriptions
- https://developers.google.com/android-publisher/api-ref/rest/v3/purchases.subscriptionsv2
- https://developer.android.com/google/play/billing/test

## Account-free app purchases (1.039)

`googleplayaccess` is a shared, purchase-only adapter. Applications supply trusted
package/product/base-plan mappings and a random `gpa_` + 64-hex device secret held
in native secure storage. No email address is returned by Play Billing, and no
website user is created. `accountId()` supplies the obfuscated checkout identifier;
`verify()` validates a Play receipt and binds this device to paid access; `status()`
returns a bounded offline lease. Device secrets are stored only as package-scoped
hashes. Purchase tokens retain the existing encryption and reconciliation worker.

A verified receipt can restore paid access on another device, including a known
legacy account-bound purchase. It never returns that account's identity, API key,
checklist or other private data. Apps must reject purchase-only credentials at
private account endpoints. Device-local data identity stays stable across renewals
and restoration on that installation; a reinstall restores access, not local data.
Existing account-based grants, purchases and lifetime access remain supported.

`resources/mobile/play-purchases.js` is the shared framework-independent app
orchestrator. Inject native product/purchase/restore methods, secure access storage,
HTTP request adapter, content-change callback and the trusted product mapping.
Subscribe checks for an owned subscription before opening checkout. Each app may
vendor this exact file for reproducible builds; do not fork its purchase logic.
The Grass App keeps that copy at `src/shared/play-purchases.js`.

Validate fresh anonymous purchase, cancellation, pending payment, reinstall/restore,
network interruption, acknowledgement retry, renewal/replacement and strict
private-data isolation. The PDO fixture in Grassguide covers server behavior;
licence-tester checkout on a physical Play-installed build remains required.
