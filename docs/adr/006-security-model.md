# ADR 006: Treat every website request as untrusted visitor input and secure each surface on the server

## Status

Accepted (2026-11-27). Amended (2026-12-02): permissions per task, see [Amendment](#amendment-permissions-per-task).
Amended (2026-12-04): permissions per form, see [Amendment](#amendment-permissions-per-form).
Amended (2026-12-07): money, documents and customer data, see [Amendment](#amendment-money-documents-and-customer-data).
Amended (2026-12-14): offline payments, extra payments and missed invoices, see
[Amendment](#amendment-offline-payments-extra-payments-and-missed-invoices).
The own fixed-window counters (`AttemptLimiter`) are superseded by [ADR 044](044-rate-limits-use-symfony-rate-limiter.md)
(2026-12-14).

## Context

0.5.0 is the first release recommended for production hosts. The website side of the bundle accepts anonymous input:
wizard steps, file uploads, page links that fill in answers, discount codes, receipt previews and payment callbacks.
The admin side is reached through Sulu's admin API, and outgoing webhooks post submission data to third parties.

Before 0.5.0 the controls existed, but nobody had written down which party is trusted for what. A review of the
public surface (uploads, webhooks, payment callbacks, discount codes, spam guard, CSRF, admin authorisation, mail
headers, Twig escaping and exports) found four real gaps: a race between two payment callbacks, discount codes that
the receipt preview applied without the step's checks, mail templates that expanded placeholders inside answers, and
CSV exports that left full-width formula prefixes active. They are fixed; this ADR records the model they were fixed
against, so the next feature does not reopen it.

## Decision

1. **Trust boundaries.** There are four parties, and only the server decides:

   ```mermaid
   flowchart LR
       V[Visitor browser<br/>untrusted] -->|wizard, uploads, previews, links| W[Website kernel]
       P[Payment provider<br/>trusted only via its API] -->|callback with transaction id| W
       W -->|fetchStatus| P
       E[Editor in Sulu admin<br/>trusted per permission] -->|/admin/api/fw| A[Admin kernel]
       W --> D[(fw_* tables, upload storage)]
       A --> D
       D -->|Messenger worker| R[Webhook receiver<br/>verifies signature]
   ```

2. **Visitor input is validated per field on the server.** Every step is a Symfony form built by
   `DynamicWizardStepType`, with CSRF protection from `framework.csrf_protection`. Field type handlers validate the
   value; client-side checks are a convenience only. Values from a page link (`WizardPrefill`) pass the same field
   validation. Fixed-value and locked fields are *enforced*: the server writes the configured or linked value and
   ignores what the browser posts.
3. **Spam and abuse limits run per session and per IP address.** `SpamGuard` combines a honeypot field
   (`_fw_hp`), a minimum time between opening and finishing a wizard, and fixed-window limits in the application
   cache (`AttemptLimiter`) for finished wizards, receipt previews and live validation. `DiscountCodeCheck` limits
   wrong discount codes per IP address and is the only place that decides whether a code applies, for both the step
   and the receipt preview. A captcha (`yiggle_form_wizard.spam_protection.captcha`) is opt-in per form.
4. **Uploads are private files.** Files are checked against the field's `FileKind` MIME types and its size limit
   (capped by `yiggle_form_wizard.uploads.max_file_size_mb`), stored through `WizardFileStorageInterface` outside the
   web root, and never served by a public URL. During the wizard, `SessionUploadOwnership` ties each file to the
   visitor's session; afterwards only `SubmissionFileDownloadController` serves it, behind the Sulu security context
   `SubmissionAdminKeys::SECURITY_CONTEXT`, with a `Content-Disposition` attachment header built by `HeaderUtils`.
5. **Payments follow a pull model.** `PaymentWebhookController` accepts only a transaction id. `PaymentStatusProcessor`
   asks the provider for the status (`PaymentProviderInterface::fetchStatus`) instead of trusting the callback body,
   and `SubmissionPaymentRepositoryInterface::claimTransition` moves the status with a compare-and-set, so two
   concurrent callbacks complete a submission once. The amount is set by the server when the payment is created and
   never read from the browser or the callback.
6. **Admin access goes through Sulu permissions.** Every admin controller implements `SecuredControllerInterface`
   with one of three security contexts in the *Form Wizard* group:
   - `FormAdminPermissions::SECURITY_CONTEXT`: forms, discount codes, webhook attempts and test mails;
   - `SubmissionAdminKeys::SECURITY_CONTEXT`: submissions, exports, file downloads and resent confirmations;
   - `ProcessingAdminKeys::SECURITY_CONTEXT`: the processing dashboard.

   The admin classes (`FormAdmin`, `SubmissionAdmin`, `ProcessingAdmin`, `CommerceAdmin`, `WebhookAdmin`) only
   register views the user has permission for. Form settings, webhook secrets included, are readable with view
   permission on forms; answers need view permission on submissions.
7. **Output is escaped where it is rendered.** Twig auto-escaping stays on for mails and admin templates; answers are
   never marked safe. `MailTemplateRenderer` replaces placeholders in a single pass, so a placeholder typed into an
   answer stays literal text. Mail headers are built through Symfony Mime, which rejects line breaks in addresses and
   subjects. CSV and spreadsheet exports prefix values that start with a formula character, full-width forms included.
8. **Outgoing webhooks are signed, and receivers verify.** `SendWebhookHandler` sends
   `X-Form-Wizard-Signature: t=<unix time>,v1=<hex HMAC-SHA256 of "<t>.<body>">` with the webhook's secret, plus
   `X-Form-Wizard-Event` and an `X-Form-Wizard-Delivery` id derived from submission, webhook and event, so retries
   repeat it. Replay protection is the receiver's job: it checks
   the signature, rejects old timestamps and ignores a delivery id it has already seen. Deliveries go through
   `NoPrivateNetworkHttpClient`, so a webhook URL cannot reach private or loopback addresses (no SSRF into the host's
   network); such a delivery fails once and is not retried.

9. **Editors preview through a signed link.** `FormPreviewLinkController` (view permission on forms) returns a link
   to the website route `/_wizard/form-preview/{id}`, signed with `yiggle_form_wizard.uri_signer` and valid for five
   minutes. Opening it stores a grant for that one form in the session (`FormPreviewAccess`, one hour) and redirects
   to the address without the signature. The preview runs on the website, because only there the host's layout and
   assets load. `WizardRuntime` in preview mode never calls `WizardCompletionService::complete()`, so no submission,
   mail, payment or webhook exists; finishing only marks the session as completed. Responses carry `no-store` and
   `X-Robots-Tag: noindex`. The receipt preview accepts an unpublished form only with the same grant.

### Accepted risks

- **A preview link opens an unpublished form for whoever has it.** Within its five minutes the signed link works in
  any browser, and the grant then lasts an hour in that session. It only shows the form; nothing can be stored or sent
  through it. Files uploaded in a preview stay in temporary upload storage until `yiggle:hive:purge-uploads`
  removes them.

- **Prefilled and locked values are visitor input.** Anyone can change a page link. A locked field stops the visitor
  from editing the value in the wizard, not from opening a link with another value. Never put a price, a discount or
  an access decision in a link parameter; use a discount code or a separate form instead.
- **IP-based limits need `trusted_proxies`.** Behind a load balancer or CDN every visitor shares the proxy's address
  unless `framework.trusted_proxies` and `trusted_headers` are set. The limits then hit all visitors at once, or none
  when the proxy rotates addresses.
- **The fake payment provider can be forced on.** It is enabled in debug mode only, unless a host sets
  `yiggle_hive.commerce.payment.fake.enabled: true`. Its `fw_fake_payment` route lets anyone mark a payment as
  paid, so that setting must never reach production. The bundle still boots with it, because staging environments
  without a provider account need it, but `yiggle:hive:check` reports an error for it outside debug mode.
- **Webhook secrets are stored in plain text.** HMAC needs the secret itself, so it lives in the form's webhook
  settings in `hive_forms`. Anyone with database access can read it; in the admin only users with view permission on
  integrations (see the amendment below). Rotate a secret by
  changing it in the admin and in the receiver.
- **Limits are best effort.** The fixed-window counters live in the application cache; clearing the cache or using
  a per-server cache on several servers resets or splits them. They stop casual abuse, not a distributed attack.

### Amendment: permissions per task

Point 6 gives anyone who may view a form its webhook secrets, and anyone who may edit it its payment and integration
settings. With the settings tabs of [ADR 015](015-settings-screens-for-editors.md) permissions follow the tasks:

- **New security contexts** in the *Form Wizard* group, each with view and edit:
  `yiggle.hive.integrations` (the *Integrations* tab, webhook log, test message, secret rotation) and
  `yiggle.hive.payment` (the *Payment* tab and discount codes, registered by `Commerce` only when it is
  installed).
- **Export is its own permission** on the submissions context, because an export moves personal data out of the
  admin in bulk; viewing submissions no longer implies it.
- **Same rule on every path.** Tabs and toolbar actions are only registered when permitted, and every admin controller
  and the form payload enforce the same rule server-side: without integrations view the secret is never sent to the
  browser, and without integrations or payment edit those values in a form `PUT` are rejected, not ignored.
- **Read-only mode.** With view but not edit on forms, the builder and the settings tabs render read-only and offer no
  action that would fail.
- **No role loses access on upgrade.** A bundle migration grants the new contexts to every role with the matching
  form permissions and export to every role with view on submissions; this is the one migration that writes Sulu's
  `se_permissions` table ([ADR 012](012-bundle-owned-migrations.md), exception).

Sulu permission types are fixed, so export is its own context, `yiggle.hive.submissions_export`, with
view only. Point 6 is superseded where it differs.

### Amendment: permissions per form

Security contexts are per area, so a role that may view submissions sees those of every form, which blocks
organisations with several teams. Forms now carry Sulu object permissions:

- **Sulu's own model.** Permissions per role are stored in Sulu's `se_access_controls` table against the configured
  form class and the form's uuid, edited on a *Permissions* tab built from Sulu's `permission_details` form. The tab
  and saving need the *security* permission on `FormAdminPermissions::SECURITY_CONTEXT`. `FormAccessControlProvider`
  accepts the form class for Sulu, so the domain entity does not implement Sulu's `SecuredEntityInterface`.
- **One form, every context.** `FormAccessInterface::isGranted()` checks a `SecurityCondition` with the endpoint's own
  security context and the form as object. Sulu then narrows that context's permission by the form's permissions, so
  one setting covers the form, its submissions, exports, file downloads, resent confirmations and integrations.
- **Off by default.** A form without permissions of its own falls back to the security contexts, as before.
- **Every path is checked on the server.** Each admin endpoint for a form or one of its submissions checks the form,
  with the permission Sulu's security listener derives from the HTTP method. The forms list (and with it the form
  picker on pages) leaves out `deniedFormUuids()` in SQL; the submissions list is per form.

Accepted risks: Sulu's admin search filters by security context only, so a restricted form's title can appear in its
results; opening it is refused. The processing dashboard lists across forms and is for technical roles (ADR 017).

Discount codes and code series limited to forms are checked against every one of those forms under the payment
security context, view for reads and edit for writes, both for the stored forms and for the forms in a write
payload. Codes for every form stay governed by the payment context alone. Their lists leave out denied forms in SQL
with a `LIKE` on the encoded JSON `forms` column (`FormsColumnFilter`), so it runs on every supported database.

### Amendment: money, documents and customer data

Phase 10 (orders, VAT, invoices, refunds, availability) added the most sensitive surfaces. A security review checked
them against the threat table of the commerce plan and OWASP ASVS level 2. The rules:

- **Amounts only from the server.** Order lines are built from field configuration and order line sources;
  quantities are capped at the field's bounds, the currency comes from the form's payment settings, and an order
  whose lines do not add up to the receipt is refused. A refund is posted as quantities per line and an idempotency
  key, never as an amount; the order row is locked while it is reserved and the key is passed to the provider.
- **Signed customer links.** Invoice links (30 days) and payment retry links (14 days) are signed with
  `yiggle_hive.uri_signer`; an invoice link also names its order. Every failure is a 404. Opening a retry link only
  shows a button, and the payment starts on a same-host POST.
- **Documents served locked down.** Invoices go out with `default-src 'none'`, `frame-ancestors 'none'`,
  `nosniff`, `no-referrer`, `noindex` and `no-store`. Dompdf runs without remote resources, PHP or JavaScript.
- **Outbound calls to fixed hosts.** VIES is called on a fixed URL with the number in the body, a 5 second timeout,
  no redirects and a per-IP limit; no answer leaves the number *pending* and VAT is charged. Webhooks keep
  `NoPrivateNetworkHttpClient`.
- **Shop settings are their own permission.** `yiggle.hive.shop_settings` (view, edit) covers the business details,
  bank account, VAT and invoice numbering, which apply to every form; it is separate from `yiggle.hive.payment`, which
  object permissions narrow per form. Every change is logged and the old and new invoice address are mailed.
- **Refunds need payment view and edit plus submissions view, per form.** The *Payment* and *Documents* sections
  and the invoice download in the inbox need submissions view on the form.
- **No personal data in logs.** Identifiers only; spam and limit warnings log the network with the host part zeroed.

Accepted risks:

- **Admin API writes rely on Sulu's session cookie.** Like Sulu's own API, the refund, shop settings and discount
  endpoints carry no CSRF token; the `SameSite=Lax` session cookie (Symfony default) protects them. A host that sets
  `cookie_samesite: none` opens every Sulu admin write, not only these.
- **Signed customer links are bearer links.** Whoever has the mail has the invoice and the pay page until the link
  expires. The link's host comes from the submission's return URL, so `trusted_hosts` is required.
- **Submission viewers see the money.** Payment lines and documents are part of the person's record.
- **No VIES answer means VAT is charged.** Correcting it later takes a credit note.
- **The fresh-install scan runs without Commerce.** The OWASP ZAP baseline therefore does not reach the payment and
  invoice routes; their headers and access rules are locked by tests instead (see *Enforcement*).

### Amendment: offline payments, extra payments and missed invoices

0.7 added admin actions that move money or issue documents, reviewed the same way:

- ***Mark as paid…* and *Undo "paid"* need submissions view and edit on the form.** The day received lies between the
  day the order was placed and today; an undo is refused once the order has an invoice.
- ***Send back…* needs payment view and edit plus submissions view on the form.** Only a completed payment of the
  same submission that the order does not keep qualifies, for its stored amount, once, under an idempotency key.
- **One order changes one at a time.** Marking, undoing and issuing a missed invoice reload the order under its row
  lock (`OrderStoreInterface::exclusively()`), as reserving a refund does, so a double click or a worker running at
  the same moment sees what the other did.
- **Provider amounts come from the provider call.** Refunded and charged-back amounts are read by `fetchPayment()`,
  never from the webhook body; they cannot be negative, a chargeback only grows and is capped at the payment.

Accepted risks:

- **A submissions editor can record money as received.** Handling a cash or transfer payment is part of handling the
  person, so it needs no payment permission; it issues the invoice when the form sends one. Every mark and undo is in
  the activity log.
- **The new admin writes rely on Sulu's session cookie**, as the earlier ones do (see the amendment above).

## Consequences

*Positive.* A feature that adds a website surface has a checklist: validate per field on the server, limit per IP or
session, keep files private, read state from the provider, escape on output. Hosts know exactly which settings they
own (`trusted_proxies`, the fake provider, secrets, captcha).

*Negative.* Some protection depends on host configuration the bundle cannot check, such as proxies and cache
sharing. Webhook receivers must implement timestamp and delivery-id checks themselves.

## Alternatives considered

- **Sign prefill links.** Makes links tamper-proof but forces editors to generate them through the admin and breaks
  links shared by hand. Links stay convenience only; anything that must not be changed does not go in a link.
- **Symfony RateLimiter.** Adds `symfony/rate-limiter` and lock configuration for counters the cache already holds.
  `AttemptLimiter` keeps the dependency list and hosting requirements small; hosts that need more can put a limiter
  or WAF in front.
- **Encrypt webhook secrets at rest.** Moves the problem to a key the same server must read; it protects against a
  leaked database dump only, at the cost of a key-management step for every host.
- **Refuse the fake provider when `kernel.debug` is false.** Blocks staging environments that run without debug and
  without a provider account.

## Affected contexts

`Submission` (UserInterface: flow, field types, spam guard, file download), `Upload`, `Commerce` (payment
processing, discount codes, orders, VAT and VIES, invoices, refunds, shop settings), `Mail` (templates), `Webhook` (delivery), `Form` (webhook settings, admin permissions).

## Enforcement

- `tests/Unit/Submission/UserInterface/Security/SpamGuardTest.php` and
  `tests/Functional/Submission/SpamProtectionFunctionalTest.php`: honeypot, timing and per-IP limits.
- `tests/Unit/Submission/UserInterface/Flow/WizardPrefillTest.php` and
  `tests/Functional/Submission/WizardPrefillFunctionalTest.php`: link values are validated and locked fields
  enforced.
- `tests/Unit/Commerce/UserInterface/Discount/DiscountCodeCheckTest.php`: one decision and limit for discount codes.
- `tests/Unit/Mail/Application/Template/MailTemplateRendererTest.php`: placeholders inside answers stay literal.
- `tests/Unit/Submission/Infrastructure/Export/XlsxWriterTest.php` and
  `tests/Functional/Submission/ExportControllerFunctionalTest.php`: formula prefixes and export access.
- `tests/Functional/Webhook/WebhookDeliveryFunctionalTest.php`: signature header format and private addresses
  refused.
- `tests/Functional/Shared/FormObjectPermissionFunctionalTest.php`: a role without access to a form reaches none of
  its admin endpoints, and other forms stay reachable.
- `tests/Functional/Commerce/StoredOrderLinesFunctionalTest.php`: order lines from the server only.
- `tests/Functional/Commerce/RefundAdminFunctionalTest.php` and
  `tests/Integration/Commerce/Infrastructure/Doctrine/RefundReservationMySqlTest.php`: refund permissions, server
  amounts, replayed and parallel refunds.
- `tests/Functional/Commerce/InvoiceDownloadFunctionalTest.php` and
  `tests/Unit/Commerce/UserInterface/Http/InvoiceResponseTest.php`: signed, expiring, order-bound invoice links,
  escaped invoice HTML and the invoice response headers.
- `tests/Functional/Commerce/PaymentRetryFunctionalTest.php`: signed retry links and same-host POST.
- `tests/Functional/Commerce/ShopSettingsAdminFunctionalTest.php` and
  `tests/Functional/Shared/AdminPermissionFunctionalTest.php`: the shop settings permission.
- Guardrails a build fails on:
  - SQL: `tests/Support/PHPStan/SqlLiteralStringRule.php` (registered in `phpstan.neon`) requires literal query text
    for `QueryBuilder::where/andWhere/orWhere/having/andHaving/orHaving` (ORM and DBAL),
    `Connection::executeQuery/executeStatement/prepare/fetch*/iterate*` and `EntityManager::createQuery/createNativeQuery`;
    values go in as parameters. Only the migration tests, which replay generated migration SQL, are exempt.
  - Templates: `tests/Unit/Shared/TwigRawOutputTest.php` fails on a `|raw` or `autoescape false` in `templates/` that
    is not allowlisted with a reason. Rich text goes through `sanitize_html`.
  - JavaScript: `tests/js/dom_sinks.test.mjs` fails on `innerHTML`, `outerHTML`, `insertAdjacentHTML`,
    `document.write`, `eval` and `new Function` in `assets/` outside its allowlist, and on `dangerouslySetInnerHTML`
    in `assets/admin/`.
  - Dependencies: `composer audit` in CI, `npm audit --omit=dev` on the admin build of the fresh-install job,
    Dependabot for Composer, npm and GitHub Actions.
  - Dynamic scan: `tests/Browser/zap-baseline.sh` runs an OWASP ZAP baseline nightly against the wizard page, its
    Turbo frame, the payment return page and the receipt preview, and fails on a medium or high alert. The CSP and
    anti-clickjacking headers are left to the host ([ADR 020](020-frontend-contract.md)).
  - Disclosure: `SECURITY.md`.
- Code review for the rest: CSRF and auto-escaping are framework defaults a test cannot meaningfully lock, and a new
  admin controller must implement `SecuredControllerInterface`, which reviewers check against this ADR.
