# Operating

> **Who is this for:** whoever keeps the site running.
> **What you will know:** what to monitor, how to handle failed messages and spam, and how to fix common problems.

*Monitoring, failed messages and troubleshooting are being written for 0.5.0.*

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
   yiggle_form_wizard:
       commerce:
           payment:
               fake:
                   enabled: true
   ```

3. **Keep uploads outside the web root.** The default, `var/form_wizard_uploads`, is. If you point
   `yiggle_form_wizard.uploads` at another directory or a filesystem service, it must not be reachable by URL.
   Editors download files through the admin only.
4. **Give admin roles only the permissions they need.** In *Settings > User roles*, the *Form Wizard* group has
   three permissions:

   | Permission | Covers |
   |------------|--------|
   | `yiggle.dynamic_form_wizard` | Forms, discount codes, webhook attempts, test mails. Includes webhook secrets. |
   | `yiggle.dynamic_form_wizard_submissions` | Submissions and their answers, exports, file downloads, resent confirmations. |
   | `yiggle.dynamic_form_wizard_processing` | The processing dashboard. |

5. **Use a shared cache when you run more than one web server.** The limits are counted in the application cache.
   With a cache per server, each server counts on its own.

### Spam protection

Every wizard is protected without extra setup. Tune it under `yiggle_form_wizard.spam_protection`:

| Option | Default | What it does |
|--------|---------|--------------|
| `honeypot` | `true` | Hidden field that only bots fill in. |
| `min_seconds` | `3` | A wizard finished faster than this is rejected. |
| `max_completions` | `20` | Finished wizards per IP address per interval. |
| `max_previews` | `600` | Price previews and live checks per IP address per interval. |
| `max_discount_attempts` | `10` | Wrong discount codes per IP address per interval. |
| `max_customer_mails` | `5` | Confirmation mails to one e-mail address per interval. |
| `interval` | `3600` | Length of the counting window, in seconds. |
| `captcha.provider` | `null` | Set to `turnstile` with `site_key` and `secret_key`, then tick *Ask for a captcha* on a form. |

Set a number to `0` to switch that check off. Clearing the cache resets the counters.

### Page links that fill in answers

A page link such as `?package=gold` fills in an answer, and a locked field keeps the visitor from changing it in the
wizard. The visitor can still edit the link itself. The bundle checks the value like any other answer, but it cannot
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
| `X-Form-Wizard-Signature` | `t=<unix time>,v1=<hex HMAC-SHA256 of "<t>.<raw body>" with the webhook secret>` |
| `X-Form-Wizard-Event` | The event, for example `submission.completed`. |
| `X-Form-Wizard-Delivery` | One id per submission, webhook and event; a retry sends the same id. |

Ask whoever builds the receiver to:

1. recompute the signature over the raw body and compare it in constant time;
2. reject a timestamp older than five minutes;
3. ignore a delivery id it has already processed, because failed deliveries are retried.

Webhook URLs cannot point at private or local network addresses. The secret is stored as you enter it, because the
signature needs it. When it leaks, change it in the form and in the receiver at the same time.
