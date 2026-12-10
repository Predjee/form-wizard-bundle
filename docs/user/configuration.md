# Configuration

> **Who is this for:** site builders tuning the bundle for their project.
> **What you will know:** what every option does, its default, and when to change it.

All options live under `yiggle_hive` in `config/packages/yiggle_hive.yaml`, a file you only need when you change one.
Every option has a working default; the sender and the Mollie settings are read from the environment variables
`YIGGLE_HIVE_DEFAULT_FROM_EMAIL`, `YIGGLE_HIVE_DEFAULT_FROM_NAME`, `YIGGLE_HIVE_MOLLIE_API_KEY` and
`YIGGLE_HIVE_MOLLIE_WEBHOOK_URL_BASE` unless you set them here. The full reference with descriptions:

```bash
bin/console config:dump-reference yiggle_hive
```

`bin/console debug:hive` shows the configuration that is actually in use, with secrets masked.

## A typical configuration

```yaml
# config/packages/yiggle_hive.yaml
yiggle_hive:
    notifiers:
        email:
            default_from_name: 'Avond4daagse Utrecht'
    mail:
        brand_color: '#a3c644'
        logo_url: '/images/logo-mail.png'
        footer_text: "Avond4daagse Utrecht\ninfo@example.com"
    retention:
        months: 24
```

## Sender of the mails

| Option | Default | Change it when |
|--------|---------|----------------|
| `notifiers.email.default_from_email` | `YIGGLE_HIVE_DEFAULT_FROM_EMAIL`, else `noreply@domain.tld` | Always. Use an address your mailer may send from (SPF/DKIM), or mails end up as spam. |
| `notifiers.email.default_from_name` | `YIGGLE_HIVE_DEFAULT_FROM_NAME`, else `Yiggle Hive` | Always; visitors see this name. |

A form can set its own sender on its *Emails* tab, under *Sender*.

## Look of the mails

| Option | Default | Change it when |
|--------|---------|----------------|
| `mail.brand_color` | `#0f172a` | You want buttons and accents in your house color. |
| `mail.logo_url` | `null` (no logo) | You want a logo above every mail. Absolute, or relative to the site the form was filled in on. |
| `mail.footer_text` | `null` (none) | You want your address or contact details below every mail. |
| `mail.theme.<token>` | bundle defaults | The mail must match your house style more closely. Tokens: `text`, `body`, `muted`, `subtle`, `border`, `border_strong`, `background`, `surface`, `on_brand`, `font_family`, `radius_lg`, `radius_md`, `radius_sm`. Colors are hex, radii whole pixels (0–40). |
| `mail.templates.<name>` | none | Editors need a different mail layout for some forms. |

Editors can override color, logo and footer per form. Templates you register appear as a choice under *Branding* on the form's *Emails* tab:

```yaml
yiggle_hive:
    mail:
        templates:
            event:
                label: 'Event mail'
                html: 'emails/event.html.twig'
                text: 'emails/event.txt.twig' # optional, defaults to the bundle's plain-text template
```

To change the default template for the whole site, override it the standard Symfony way: copy
`templates/notification/mail/wizard_mail.html.twig` (and `wizard_mail.txt.twig`) from the bundle to
`templates/bundles/YiggleHiveBundle/notification/mail/`. A template receives `wizard`, `branding` (`brandColor`,
`logoUrl`, `footerText`), `senderName`, `introText`, `introPlain`, `fields`, `showData`, `receipt`, `currency` and
`reference`; with payments also `paymentStatus` and `paymentUrl` (use `|default(null)`, they are absent otherwise).

## Look of the wizard

| Option | Default | Change it when |
|--------|---------|----------------|
| `theme.classes.<element>` | none | You use a CSS framework. Adds classes per element, for example `button_primary: 'btn btn-primary'` or `input: 'form-control'`; `width_1` … `width_12` style the field widths. |
| `theme.heading_level` | `2` | The page around the form already uses `h2` for something else. Sets the step title level (1–5). |
| `theme.page_template` | `null` (minimal page) | The stand-alone pages, such as *Pay again*, should use your site layout. The template must define a `body` block, for example `base.html.twig`. |
| `preview.template` | `null` (default page template of the webspace) | The editor *Preview* should use another page layout than your default page template. Set a Twig template that defines a `content` block, for example `pages/preview.html.twig`; `yiggle:hive:check` reports a template that does not exist. |

The editor *Preview* renders the form inside a page of the webspace that has the form's language (the first webspace
when none has it), so your layout, stylesheet and scripts load as on a page with the form block. It does not look for
a page that holds the form, so it also works for a form that is not on any page yet. Without a Sulu website, or when
the default page template cannot be found, the preview falls back to `theme.page_template`.

Developers who want to change the markup itself: see the [developer guide](../developer/README.md).

## Uploads

| Option | Default | Change it when |
|--------|---------|----------------|
| `uploads.directory` | `%kernel.project_dir%/var/form_wizard_uploads` | The default is not writable or not kept between deploys. Keep it outside the web root. |
| `uploads.filesystem` | `null` | Files must go to S3 or another storage. Set the service id of a `League\Flysystem\FilesystemOperator`; `directory` is then ignored. |
| `uploads.max_file_size_mb` | `10` | You allow larger or want smaller files. Editors can only choose a lower limit per field. |

Make sure PHP's `upload_max_filesize` and `post_max_size` are at least as large as `max_file_size_mb`.

## Limits

| Option | Default | Change it when |
|--------|---------|----------------|
| `limits.max_repeatable_rows` | `50` | A repeatable group legitimately needs more rows, for example a school registering a whole class. Editors can only choose a lower maximum. |

## Background processing

| Option | Default | Change it when |
|--------|---------|----------------|
| `processing.queue_transport` | `async` | Your Messenger config routes the bundle messages to a transport with another name. |
| `processing.failure_transport` | `failed` | Your `framework.messenger.failure_transport` has another name. |

These only tell the [processing dashboard](operating.md#monitoring) where to look; the routing itself is set in
`framework.messenger`, see [Installation](installation.md#5-route-the-background-messages).

## Capacity

| Option | Default | Change it when |
|--------|---------|----------------|
| `capacity.reservation_minutes` | `30` | Payments regularly take longer, or places of abandoned payments should come free sooner. At most 1440 (one day). |

A submission waiting for payment holds its place, and a single-use discount code, this long after its payment started.

## Retention

| Option | Default | Change it when |
|--------|---------|----------------|
| `retention.months` | `null` (keep) | Your privacy policy sets a period for forms set to *Site default*, for example `24`. |
| `retention.anonymize_paid` | `false` | Your bookkeeping needs paid and refunded submissions kept. They are then stripped of answers, files and internal note instead of deleted. |

See [Retention and purging](submissions.md#retention-and-purging).

## Spam protection

| Option | Default | Change it when |
|--------|---------|----------------|
| `spam_protection.honeypot` | `true` | Never, unless it conflicts with your own spam measure. |
| `spam_protection.min_seconds` | `3` | Visitors with a password manager or autofill get rejected. `0` switches it off. Does not apply to a first view served from a shared cache (see *HTTP cache and Varnish* in `operating.md`). |
| `spam_protection.max_completions` | `20` | Many visitors share one IP address, for example a school network. |
| `spam_protection.max_previews` | `600` | Long forms with many priced fields hit the limit. |
| `spam_protection.max_discount_attempts` | `10` | You see guessing of discount codes (lower) or visitors complain (higher). |
| `spam_protection.max_vat_checks` | `10` | Many VAT numbers are left "still to be checked" although the EU VAT register is up (higher). |
| `spam_protection.max_customer_mails` | `5` | One person legitimately registers many times, for example a parent for several children. |
| `spam_protection.interval` | `3600` | The window the limits above count in, in seconds (at least 60). |
| `spam_protection.captcha.provider` | `null` | Bots get through the checks above. Set `turnstile`. |
| `spam_protection.captcha.site_key` | `null` | With `provider: turnstile`. |
| `spam_protection.captcha.secret_key` | `null` | With `provider: turnstile`. |

Limits count per IP address. Behind a proxy or CDN, configure `framework.trusted_proxies` first, see
[Operating](operating.md#before-you-go-live).

```yaml
yiggle_hive:
    spam_protection:
        captcha:
            provider: turnstile
            site_key: '%env(TURNSTILE_SITE_KEY)%'
            secret_key: '%env(TURNSTILE_SECRET_KEY)%'
```

Then tick *Ask for a captcha* on the forms that need it. The widget appears on the last step and the server verifies it
before anything is stored.

## Payments

| Option | Default | Change it when |
|--------|---------|----------------|
| `commerce.enabled` | `true` | You only need forms. `false` removes price fields, payments, discount codes and VAT from the bundle and the admin. |
| `commerce.discount_codes.max_codes_per_run` | `10000` | Editors need more codes in one series save (up to 100 000), or a smaller limit keeps saves short. |
| `commerce.tax_rate_check.enabled` | `false` | You want a weekly comparison of your VAT rates with the official rates of the European Commission. It sends the member state codes and dates to the Commission's Taxes in Europe Database and only reports differences in the shop settings; it never changes a rate. |
| `commerce.invoices.keep_years` | `7` | Your country requires keeping invoices for a different period. Until then, retention keeps a submission with an invoice as a record without answers. |
| `commerce.payment.mollie.api_key` | `YIGGLE_HIVE_MOLLIE_API_KEY`, else none | You take payments with Mollie. A `test_` key locally, a `live_` key in production. |
| `commerce.payment.mollie.enabled` | `null` (on when a key is set) | You want Mollie off while a key is configured. `true` without a key is rejected. |
| `commerce.payment.mollie.webhook_url_base` | `YIGGLE_HIVE_MOLLIE_WEBHOOK_URL_BASE`, else the current URL | You test locally; Mollie cannot call `localhost`. Set the public URL of a tunnel, for example `https://abc123.ngrok.app`. |
| `commerce.payment.fake.enabled` | `null` (debug mode only) | You test payments in CI. **Never in production.** |

### Testing payments locally

- **Test payment provider** (no account needed). In debug mode, choose *Test payment* as the form's payment provider.
  Its checkout page offers *Paid*, *Cancelled* and *Failed* and runs the normal processing, so mails and status screens
  behave as in production.
- **Mollie through a tunnel.** Expose your local site with ngrok, Cloudflare Tunnel or Expose, set
  `webhook_url_base` to its public URL and use a Mollie test key. Without a tunnel, starting a Mollie payment on
  `localhost` fails with a clear error.

## Form editor

| Option | Default | Change it when |
|--------|---------|----------------|
| `admin.form_editor` | `builder` | Your editors need the old block editor on the *Steps & fields* tab for a while: set it to `blocks`. That value is deprecated and removed in 2.0 at the earliest. |

Rebuild the Sulu admin after changing it (`bin/adminconsole sulu:admin:update-build`); `yiggle:hive:check`
reports an admin build that does not contain the builder yet. Both editors read and save the same form, so you can
switch at any time.

## Developer options

`enable_sulu` switches the Sulu admin integration. Leave it out: it is on when `SuluAdminBundle` is registered and
off in a plain Symfony application. `false` turns the admin off in a Sulu host; `true` without Sulu is a
configuration error.

`objects` is for developers who extend the bundle's entities; it is described in the
[developer guide](../developer/README.md).
