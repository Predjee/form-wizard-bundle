# ADR 044: Count rate limits with Symfony RateLimiter

## Status

Accepted (2026-12-14). Supersedes the *Symfony RateLimiter* alternative of
[ADR 006](006-security-model.md#alternatives-considered) and its own fixed-window counters.

## Context

ADR 006 limits finished forms, receipt previews, discount codes, VAT number checks and customer mails per IP or
e-mail address. It counted them with its own fixed-window counter in the application cache, and rejected
`symfony/rate-limiter` because it would add a package and lock configuration. That counter has since taken on Symfony
Lock and the application cache itself, so the component no longer costs a host anything the bundle does not already
need. A fixed window also lets a client use its limit twice in a row around the end of a window.

Counting attempts is a generic problem that holds no domain rule, so by
[ADR 043](043-use-a-symfony-component-where-it-solves-a-generic-problem.md) the component replaces own code.

## Decision

1. **Every limit is a `RateLimiterFactory` service** with a sliding window, stored through one `CacheStorage` on
   `cache.app` (`RateLimitPolicy::STORAGE`) and serialised with `lock.factory`. The context that uses a limit registers
   it under the constant of its consumer: `SpamGuard::COMPLETION_LIMITER`, `SpamGuard::PREVIEW_LIMITER`,
   `DiscountCodeCheck::LIMITER`, `CustomerRecipientResolver::LIMITER`, `ViesVatNumberRegistry::LIMITER`.
2. **`RateLimitPolicy::of()` turns a `yiggle_hive.spam_protection` option into the limiter configuration**: the
   maximum per `interval`, and no limit at all for a maximum of 0. The options keep their names and defaults.
3. **Subjects are hashed** with `RateLimitPolicy::key()` before they become a limiter key, because the limiter keeps
   its key in the stored state.
4. **A discount code check counts once per code**, valid or not: the limiter cannot give an attempt back, and taking
   the attempt before the lookup keeps parallel guesses from passing on the same count. The last code checked is
   remembered in the session, so the live receipt checking it again costs nothing.

## Consequences

- No own rate-limit code is left to maintain; the window slides, so a client cannot double its limit at a window edge.
- `symfony/rate-limiter` becomes a dependency. It needs no service or configuration a host did not already have.
- A visitor who types a valid code uses one of `max_discount_attempts`; the default of 10 leaves room for it.
- Limits stay best effort, as ADR 006 says: they live in the application cache.

## Alternatives considered

- **Keep the own counter (ADR 006):** its reason, a smaller dependency list, no longer holds, and it keeps a fixed
  window and a lock protocol of its own to maintain.
- **Configure the limiters under `framework.rate_limiter`:** would make every host copy limiter configuration into
  its own files; the bundle's options already say what a host may change.

## Affected contexts

`Shared` (`RateLimitPolicy`), `Submission` (`SpamGuard`), `Discount` (`DiscountCodeCheck`), `Notification`
(`CustomerRecipientResolver`), `Tax` (`ViesVatNumberRegistry`); the UserInterface, Application and Infrastructure
layers that consume a limit.

## Enforcement

- `RateLimitPolicyTest` covers no limit at 0, refusing at the maximum and a limit per client.
- `SpamGuardTest`, `DiscountCodeCheckTest`, `DiscountCodeFieldTest` and `ViesVatNumberRegistryTest` cover each limit
  through its consumer.
- `composer deps` fails if the component stays listed without use.
