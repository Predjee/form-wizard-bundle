# Operating

> **Who is this for:** whoever keeps the site running.
> **What you will know:** what to monitor, how to handle failed messages and spam, and how to fix common problems.

## Monitoring

Open *Yiggle Hive > Processing* (needs `VIEW` on `yiggle.hive.processing`). The screen is meant
for developers and hosting support, uses technical terms and shows no answers or e-mail addresses. The **Overview**
refreshes every 30 seconds and shows one status per signal:

| Signal | Needs attention when | Usually means |
|--------|----------------------|---------------|
| Queue | Messages wait while the consumer is silent (error) | The worker does not run. |
| Consumer last active | Not active in the last 5 minutes (error) | The worker or its cron line stopped. |
| Missing confirmation | Paid or free submissions older than 15 minutes whose confirmation or mail to your organisation was not sent (warning) | Mails fail, the worker does not run, or a worker stopped while sending. |
| Open payments | Payments of the last 7 days still open or pending after 60 minutes (warning) | The provider's webhook does not reach the site. |
| Paid orders without invoice | A paid order on a form that sends invoices has none (warning) | A business detail is missing in the shop settings, or issuing failed; see the log. |

Below the signals, **Throughput** compares the last 24 hours with the last 7 days: registrations started, cancelled
registrations, and mails sent per type; with payments also paid or free and still awaiting payment.

The dashboard reads the transports named in `processing.queue_transport` and `processing.failure_transport`. A figure
it cannot read shows as unknown.

Outside the admin, run these after a deploy or from your monitoring:

```bash
bin/console yiggle:hive:check      # host setup
bin/console yiggle:hive:validate   # broken rules, mails without receivers, prices that cannot be charged
bin/console yiggle:hive:invoices:issue-missed   # invoices of paid orders that did not get one (with payments)
bin/console messenger:stats               # messages waiting per transport
```

The bundle commands exit with 1 when they find a problem or, for the invoices, when a paid order is still without one.

## Failed messages

A mail or webhook that keeps failing after Messenger's retries ends up in the failure transport. **Failed messages**
on the processing dashboard lists them (up to 100): when it failed, which mail or webhook, the form reference, the
number of retries and the error. When nothing failed, the list says *Nothing failed*.

- **Retry** (needs `EDIT`) dispatches the message again and removes it from the failure transport.
- **Delete** (needs `DELETE`) removes it.

A mail that was already sent is never sent twice, so retrying is always safe. Fix the cause first (see below), then
retry. **Missing confirmation** lists the submissions without a confirmation; with `EDIT` on
`yiggle.hive.submissions` you can **Send confirmation again** from there.

From the command line:

```bash
bin/console messenger:failed:show
bin/console messenger:failed:retry
```

## Troubleshooting

| Symptom | Cause | Fix |
|---------|-------|-----|
| No mails arrive, *Consumer last active* is red | The worker does not run. | Start `messenger:consume async`, or check its cron line, see [Installation](installation.md#6-run-the-worker-and-the-scheduled-commands). |
| No mails arrive, the worker runs | Mailer DSN wrong, or mails rejected. | Look at **Failed messages** for the error; check `MAILER_DSN`. |
| Mails end up as spam | The sender address is not allowed by SPF/DKIM of its domain. | Set `notifiers.email.default_from_email` to an address of your own domain. |
| Payments stay *open*, *Open payments* is orange | Mollie cannot reach the webhook. | Make sure `/_hive/…` is publicly reachable and not behind a login or firewall; locally, use a tunnel and `webhook_url_base`. |
| *Paid orders without invoice* is above 0 | A payment came in while a business detail was missing, or issuing the invoice failed. | Fill in the business details in the shop settings; the invoices follow by themselves. Otherwise read the log and run `bin/console yiggle:hive:invoices:issue-missed`. |
| Starting a payment fails on `localhost` | Mollie cannot call `localhost`. | Use the *Test payment* provider or a tunnel, see [Configuration](configuration.md#testing-payments-locally). |
| Every visitor is blocked by the spam limits | Behind a proxy all visitors share its IP address. | Set `framework.trusted_proxies`, see [Before you go live](#before-you-go-live). |
| Visitors are rejected as too fast | Autofill finishes the form within `min_seconds`. | Lower `spam_protection.min_seconds`. |
| The form shows nothing on the page | The form is a draft, closed or full, or the Stimulus controllers are not enabled. | Set the status to *Online*; check *Registrations protection*; check `assets/controllers.json`. |
| Conditional fields never appear | The `condition` controller is not loaded. | Enable it in `assets/controllers.json`. |
| The admin misses the Yiggle Hive screens or shows old ones | The admin was not rebuilt after an update, or npm kept its old copy of the admin package. | `rm -rf node_modules/@yiggle && npm install` in `assets/admin`, then `bin/adminconsole sulu:admin:update-build`. |
| Uploads fail for larger files | PHP limits are below the field's limit. | Raise `upload_max_filesize` and `post_max_size`. |
| A webhook keeps failing | The receiver answers non-`2xx`, is slow (> 10 s) or redirects. | See **Connections** on the form's *Settings* tab and use *Send test message*; ask the receiver to answer `2xx` quickly ([Integrations](integrations.md)). |
| A registration is *Over the limit* | Its payment completed after the reservation time (`capacity.reservation_minutes`), for example by bank transfer, and the places were taken by then. | Make room (raise the maximum or an option's *Places*) or cancel and refund the registration. To prevent it, offer only ways of paying that finish within the reservation time in your provider's dashboard. |
| A registration is *Paid twice* or *Paid after cancelling* | A second payment was paid while the first was open, or a payment completed after the registration was cancelled. | Open the person and use *Send back…*; see [Refunds](refunds.md#money-the-order-does-not-keep). The order keeps its own payment. |
| A rule in a mail or field never matches | It points to a deleted field or option. | Run `bin/console yiggle:hive:validate` and fix the rule. |
| `doctrine:migrations:diff` shows `hive_*` changes | Bundle migrations did not run, or the mapping was changed. | Run `doctrine:migrations:migrate`; never commit a generated `fw_*` migration. |
| *Missing confirmation* stays above 0 | Failed mails, submissions from before the worker ran, or a worker that stopped while sending (its mail is sent again by the next retry). | Retry the failed messages, or **Send confirmation again**. |

## HTTP cache and Varnish

Pages with a form work behind Symfony HttpCache (`SuluHttpCache`) and Varnish
([ADR 018](../adr/018-form-pages-and-http-cache.md)).

- **What may be cached.** Only a visitor's first view of a form, requested without a query string and without a
  session cookie. That view starts no session. Everything after it (posted steps, prefill and `return_to` links,
  the thank-you, payment and result views) uses the session, and Symfony sends it private.
- **CSRF token.** Use Symfony's stateless `submit` token, the default in the Symfony 7.2+ recipe:

  ```yaml
  framework:
      csrf_protection:
          stateless_token_ids: [submit, authenticate, logout]
      form:
          csrf_protection:
              token_id: submit
  ```

  With a session-based token every form page is private. That is safe, but the page is never shared-cached.
- **How long.** The template's Sulu cache lifetime, but never past the form's *open until* date, and at most the
  reservation time (`yiggle_hive.capacity.reservation_minutes`) for a form that limits places, so *Full*
  appears in time.
- **Clearing.** Saving a form (also its status and settings), trashing it and restoring it clears every page that
  shows it, through Sulu's cache tags. This needs a proxy client in `sulu_http_cache` (`symfony` or `varnish`) with
  tags enabled, as in Sulu's standard setup; without one there is nothing to clear.
- **Tracking parameters.** A link such as `?utm_source=…` counts as a query string and is not cached. Let Varnish
  strip tracking parameters before the lookup if campaign traffic should hit the cache.
- **Custom VCL.** Keep Sulu's rules that never cache a private response or one that sets a cookie.
- **Spam protection.** A cached first view carries the time it was cached, so the minimum time to fill in a form
  (`spam_protection.min_seconds`) does not stop a bot that fetches a cached page. The honeypot, the per-IP limit and
  the captcha still do.

## Security

The bundle treats everything a visitor sends as untrusted and checks it on the server. A few protections depend on
your hosting setup. Go through this list before you go live.

### Before you go live

1. **Set trusted proxies when the site runs behind a proxy, load balancer or CDN.** The spam limits count per IP
   address. Without this setting every visitor has the proxy's address, and the limits block everyone at once.

   ```yaml
   # config/packages/framework.yaml
   framework:
       trusted_proxies: '%env(TRUSTED_PROXIES)%'
       trusted_headers: ['x-forwarded-for', 'x-forwarded-proto', 'x-forwarded-port']
   ```

2. **Never enable the fake payment provider in production.** It shows *Paid*, *Cancelled* and *Failed* buttons that
   anyone can press. It is on in debug mode only. Make sure no production configuration contains:

   ```yaml
   yiggle_hive:
       commerce:
           payment:
               fake:
                   enabled: true
   ```

3. **Keep uploads outside the web root.** The default, `var/hive_uploads`, is. If you point
   `yiggle_hive.uploads` at another directory or a filesystem service, it must not be reachable by URL.
   Editors download files through the admin only.
4. **Give admin roles only the permissions they need.** In *Settings > User roles*, the *Yiggle Hive* group has a
   permission per task:

   | Permission | Covers |
   |------------|--------|
   | `yiggle.hive.forms` | Forms: *Steps & fields*, *Settings* and *Emails*. Add and edit allow test mails. |
   | `yiggle.hive.integrations` | The *Connections* section on *Settings*: webhooks, their deliveries, test messages and secrets. |
   | `yiggle.hive.payment` | The *Payment* tab, discount codes and series of codes, refunds (only with payments enabled). |
   | `yiggle.hive.shop_settings` | The shop settings: business details, bank account, VAT and invoice numbers, for every form. |
   | `yiggle.hive.submissions` | Submissions and their answers, file downloads, resent confirmations. |
   | `yiggle.hive.submissions_export` | Exporting submissions, which takes personal data out of the admin in bulk. |
   | `yiggle.hive.processing` | The processing dashboard. |

   Integrations and payment also need view on forms. With view but not edit, a tab opens read-only: fields are
   greyed out and there is no *Save*. Without view on integrations, *Connections* is left out of *Settings* and webhook secrets never reach the browser.

   To limit a single form to the roles of one team, see [Permissions per form](form-permissions.md).

5. **Use a shared cache and a shared lock store when you run more than one web server.** The limits are counted in
   the application cache, and every count holds a lock so requests at the same moment cannot pass on the same count.
   With a cache per server, each server counts on its own. The default lock store (`semaphore` or `flock`) only
   works within one server, so point `framework.lock` at a store all servers share, for example Redis or the database:

   ```yaml
   # config/packages/lock.yaml
   framework:
       lock: '%env(LOCK_DSN)%' # e.g. redis://localhost or the DATABASE_URL
   ```
6. **Set trusted hosts.** Return URLs after a payment are checked against the host of the request, so that check is
   only as strict as the hosts Symfony accepts. Use anchored patterns for the domains that serve the forms:

   ```yaml
   # config/packages/framework.yaml
   framework:
       trusted_hosts: ['^www\.example\.com$', '^example\.com$']
   ```

7. **Add a rate limit in front of the public routes.** The spam limits cover finished forms, previews and discount
   codes. Limit the raw request rate on `/_hive/…` (including embedded form posts) in the application or the
   reverse proxy as well, with limits that fit normal form use. Leave the payment provider's webhook route out: it
   retries on errors and must reach the site.
8. **Let only trusted editors write formatted text.** Success messages, step instructions and mail introductions
   accept HTML. The bundle cleans it when rendering (scripts, embeds, event handlers and unsafe links are removed),
   but give the edit permission only to people you trust with your site's content.

### Spam protection

Every form is protected without extra setup. Tune it under `yiggle_hive.spam_protection`:

| Option | Default | What it does |
|--------|---------|--------------|
| `honeypot` | `true` | Hidden field that only bots fill in. |
| `min_seconds` | `3` | A form finished faster than this is rejected. |
| `max_completions` | `20` | Finished forms per IP address per interval. |
| `max_previews` | `600` | Price previews and live checks per IP address per interval. |
| `max_discount_attempts` | `10` | Discount codes checked per IP address per interval; the same code again counts once. |
| `max_vat_checks` | `10` | VAT numbers checked in the EU VAT register (VIES) per IP address per interval; answers already known do not count. |
| `max_customer_mails` | `5` | Confirmation mails to one e-mail address per interval. |
| `interval` | `3600` | Length of the counting window, in seconds. |
| `captcha.provider` | `null` | Set to `turnstile` with `site_key` and `secret_key`, then tick *Ask for a captcha* on a form. |

Set a number to `0` to switch that check off. Clearing the cache resets the counters.

### Page links that fill in answers

A page link such as `?package=gold` fills in an answer, and a locked field keeps the visitor from changing it in the
form. The visitor can still edit the link itself. The bundle checks the value like any other answer, but it cannot
know whether the visitor was meant to get it. Never use a link to grant a price, a discount or access; use a
discount code or a separate form for that.

### Payments

The bundle never trusts what the browser or a payment provider's callback says about a payment. It asks the provider
for the status, and it sets the amount itself when the payment starts. Two callbacks arriving at the same time
complete a submission once.

### Webhooks

Each delivery is signed so the receiver can tell it came from your site:

| Header | Content |
|--------|---------|
| `X-Hive-Signature` | `t=<unix time>,v1=<hex HMAC-SHA256 of "<t>.<raw body>" with the webhook secret>` |
| `X-Hive-Event` | The event, for example `submission.completed`. |
| `X-Hive-Delivery` | One id per submission, webhook and event; a retry sends the same id. |

Ask whoever builds the receiver to:

1. recompute the signature over the raw body and compare it in constant time;
2. reject a timestamp older than five minutes;
3. ignore a delivery id it has already processed, because failed deliveries are retried.

Webhook URLs cannot point at private or local network addresses. The secret is stored as you enter it, because the
signature needs it. When it leaks, change it in the form and in the receiver at the same time.
