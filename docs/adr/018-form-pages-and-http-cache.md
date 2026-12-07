# ADR 018: Share only a visitor's first view of a form page, and clear it when the form changes

## Status

Accepted (2026-12-03)

## Context

A page that embeds a form block is rendered by `WizardContentController`, which extends Sulu's `ContentController`.
Sulu sets the page's shared cache headers from the template's cache lifetime (`CacheLifetimeEnhancer`), and its
content resolver tags the page with the uuid of every resource it references, so also the form's uuid under the
resource key `hive_forms`.

Before 1.0 nothing cleared that tag. A form that was edited, taken offline or trashed stayed in Symfony HttpCache or
Varnish for the template's whole cache lifetime. Whether a form page was cached at all depended on whether the request
touched the session: Symfony's session listener then marks the response private. That was implicit and changed with
the host's CSRF setup (session token or stateless `submit` token, Symfony 7.2+). Some availability rules are based on
time and cannot be announced by an event: the closing date (*open until*) and places freed when a reservation expires.

## Decision

1. **Symfony decides what is private, the bundle keeps the first view session-free.** Symfony's session listener
   already sends every response that used the session `private`, and Symfony HttpCache and Varnish (Sulu's VCL) do
   not store private responses or responses that set a cookie. The bundle adds no header rules of its own. Instead a
   visitor's first view of a form, a GET without a session cookie, reads and writes no session:
   `VisitorSession::exists()` guards the reads in `WizardPrefill`, `MergingSessionDataStorage`,
   `DynamicWizardStepType`, `WizardRuntime` (return URL) and `SessionWizardCompletionState`. Everything that carries
   visitor state (posted steps, prefill and `return_to` links, finished, held and payment views) uses the session and
   is therefore private.
2. **The spam guard's opening time travels in the form.** `SpamGuard::observe()` no longer writes on a GET. The form
   carries a signed opening time (`_fw_opened`, HMAC with `kernel.secret` over form uuid and time), and the first POST
   stores the earlier of that time and any stored one in the session.
3. **A session CSRF token keeps the page private.** The form's CSRF token is then stored in the session, so even the
   first view is private. A host that wants form pages in a shared cache uses Symfony's stateless `submit` token
   (default in the Symfony 7.2+ recipe).
4. **Time-based availability caps the shared lifetime.** For each mounted form `WizardPageCacheLifetime` lowers
   Sulu's request cache lifetime (`CacheLifetimeRequestStore::setCacheLifetime`, which only lowers) to the seconds
   left until *open until*, and to `capacity.reservation_minutes` when the form limits places
   (`CapacityService::limitsPlaces`).
5. **Changes clear the page.** `ModifyWizardFormMessageHandler` (every save, including status and settings),
   `RemoveWizardFormMessageHandler` (trash) and `WizardFormTrashItemHandler::restore` call
   `FormPageCacheInvalidatorInterface::invalidate()`. The Sulu implementation `SuluFormPageCacheInvalidator` calls
   `CacheManagerInterface::invalidateReference('hive_forms', $uuid)` on `sulu_http_cache.cache_manager`, as Sulu's own
   bundles do for their resources. Sulu defines that service only when a proxy client is configured; without one the
   invalidator does nothing. FOSHttpCache sends the queued invalidations after the response, so after the bus has
   flushed.

## Consequences

*Positive:* landing pages with a form can be shared-cached on any hosting setup, a changed, closed or trashed form
does not linger in the cache, and the bundle relies on Symfony's and Sulu's own cache rules instead of its own.

*Negative:* a cached first view carries the opening time of the moment it was cached, so the minimum-time check
cannot catch a bot that fetches a cached page; the honeypot, the per-IP limit and the captcha still apply. Pages
linked with tracking parameters (`?utm_…`) are not cached unless the proxy strips them. A form with limited places
is cached for at most the reservation time, so *Full* can show up to that long late; the server still refuses a
submission when it is full. A custom VCL that caches private responses or ignores `Set-Cookie` breaks the rules
above for every Sulu page, not only for forms.

## Alternatives considered

- **Never share a form page:** simple, but landing pages with a form are often the busiest pages of a campaign, and a
  bundle should work on every hosting setup.
- **The bundle's own header rules (`private, no-store` for visitor state):** duplicates Symfony's session listener;
  dropped during FW-959b.
- **Invalidate on every submission for forms with limited places:** places are also taken and freed by reservations
  that start and expire without an admin event; the lifetime cap covers both with one rule.

## Affected contexts

`Form` (Application port, Sulu infrastructure, admin handlers), `Submission` (UserInterface: content controller and
cache lifetime, session guards, spam guard; Application: `CapacityService`; Infrastructure: completion state).

## Enforcement

`tests/Functional/Submission/FormPageHttpCacheFunctionalTest.php` (stateless CSRF) and
`FormPageHttpCacheSessionCsrfFunctionalTest.php` (session CSRF) cover the headers;
`tests/Unit/Submission/UserInterface/HttpCache/WizardPageCacheLifetimeTest.php` the lifetimes;
`tests/Functional/Form/FormPageCacheInvalidationFunctionalTest.php` invalidation on save, trash and restore. A new
session read on the first view makes the stateless test fail.
