# ADR 018: Share only a visitor's first view of a form page, and clear it when the form changes

## Status

Accepted (2026-12-03)

## Context

A page that embeds a form block is rendered by `WizardContentController`, which extends Sulu's `ContentController`.
Sulu sets the page's shared cache headers from the template's cache lifetime (`CacheLifetimeEnhancer`), and its
content resolver tags the page with the uuid of every resource it references, so also the form's uuid under the
resource key `fw_forms`.

Before 1.0 nothing cleared that tag. A form that was edited, taken offline or trashed stayed in Symfony HttpCache or
Varnish for the template's whole cache lifetime. Whether a form page was cached at all depended on whether the request
touched the session: Symfony's session listener then marks the response private. That was implicit and changed with
the host's CSRF setup (session token or stateless `submit` token, Symfony 7.2+). Some availability rules are based on
time and cannot be announced by an event: the closing date (*open until*) and places freed when a reservation expires.

## Decision

1. **A visitor's first view may be shared, nothing else.** `WizardPageCachePolicy` keeps Sulu's public headers only
   for a GET without a query string, without a Turbo frame header, without a session cookie and without a finished
   form on the page. Every other response of a page that mounts a wizard is sent `private, no-store` without
   `s-maxage` and without `X-Reverse-Proxy-TTL`: POSTs, steps loaded in the Turbo frame, prefill links,
   `return_to` links, visitors with a session, and the finished, held and payment result views. Pages without a
   mounted wizard keep Sulu's headers unchanged.
2. **Time-based availability caps the shared lifetime.** For each mounted form the policy lowers Sulu's request
   cache lifetime (`CacheLifetimeRequestStore::setCacheLifetime`, which only lowers) to the seconds left until
   *open until*, and to `capacity.reservation_minutes` when the form limits places
   (`CapacityService::limitsPlaces`).
3. **Changes clear the page.** `ModifyWizardFormMessageHandler` (every save, including status and settings),
   `RemoveWizardFormMessageHandler` (trash) and `WizardFormTrashItemHandler::restore` call
   `FormPageCacheInvalidatorInterface::invalidate()`. The Sulu implementation `SuluFormPageCacheInvalidator` calls
   `CacheManagerInterface::invalidateReference('fw_forms', $uuid)` on `sulu_http_cache.cache_manager`. Sulu defines
   that service only when a proxy client is configured; without one the invalidator does nothing. FOSHttpCache sends
   the queued invalidations after the response, so after the bus has flushed.

## Consequences

*Positive:* a changed, closed or trashed form no longer lingers in a shared cache, and the rules for which responses
are private are explicit and tested instead of following from session side effects.

*Negative:* until the first step renders without touching the session (FW-959b), Symfony's session listener still
marks the first view private, so form pages are not shared-cached yet. Pages linked with tracking parameters
(`?utm_…`) are private unless the proxy strips them. A form with limited places is cached for at most the reservation
time, so *Full* can show up to that long late; the server still refuses a submission when it is full.

## Alternatives considered

- **Never share a form page (`private, no-store` always):** simple, but landing pages with a form are often the
  busiest pages of a campaign. Kept as the fallback for every request that carries visitor state.
- **Invalidate on every submission for forms with limited places:** places are also taken and freed by reservations
  that start and expire without an admin event; the lifetime cap covers both with one rule.

## Affected contexts

`Form` (Application port, Sulu infrastructure, admin handlers), `Submission` (UserInterface: content controller and
cache policy; Application: `CapacityService`).

## Enforcement

`tests/Unit/Submission/UserInterface/HttpCache/WizardPageCachePolicyTest.php` covers the headers and lifetimes;
`tests/Functional/Form/FormPageCacheInvalidationFunctionalTest.php` covers invalidation on save, trash and restore.
