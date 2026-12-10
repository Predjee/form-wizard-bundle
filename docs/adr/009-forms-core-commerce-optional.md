# ADR 009: Keep forms and mails as the core and make Commerce an optional context the core never depends on

## Status

Accepted (2026-11-27). The `FormPaymentProfileInterface` row of point 2 and `CommerceFeature` in point 3 are
superseded by [ADR 033](033-money-questions-through-a-port-and-contributors.md).

## Context

The bundle started as a paid-registration wizard: prices, discount codes, VAT and Mollie payments were woven
through the submission flow, mails, webhooks, export and admin. Most sites that want multi-step forms with
mails and webhooks take no payments, yet they had to configure a payment provider, saw payment tabs in the
admin and carried payment columns in exports. Hosts that do take payments still expect 0.4 behaviour after an
upgrade.

The bundle is not a webshop: it has no cart, catalogue or order model, and adding those is out of scope.
Payments exist to hold or confirm a submission, not as a product of their own.

## Decision

1. **Commerce is one context.** Prices, discount codes, VAT, payment settings, payment attempts and providers
   live in `Commerce` ([ADR 007](007-bounded-contexts-as-vertical-slices.md)). No core context
   (`Shared`, `Form`, `Submission`, `Upload`, `Mail`, `Webhook`, `Processing`) uses a `Commerce` class.

2. **Core asks through ports it owns, with neutral defaults.** Where the core needs a commerce answer, the
   port lives in the core and the core registers a default that does nothing commercial:

   | Port | Core default | Commerce implementation |
   |------|--------------|-------------------------|
   | `Form\Application\Pricing\PriceCalculatorInterface` | `NullPriceCalculator` (everything costs zero) | `PriceCalculator` |
   | `Submission\Application\Completion\CompletionGateInterface` | `DirectCompletionGate` (never holds) | `PaymentCompletionGate` |
   | `Form\Application\Commerce\FormPaymentProfileInterface` | none; `CommerceFeature` treats a missing profile as "collects no payment" | `FormPaymentProfile` |

   Commerce adds its parts to core screens through the core's autoconfigured interfaces
   ([ADR 008](008-extension-model.md)): lifecycle mails (`payment_failed`, `payment_reminder`), mail context,
   webhook fields, export columns, form admin sections, submission details, personal data, setup checks and
   processing signals.

3. **One switch.** `yiggle_form_wizard.commerce.enabled` (default `true` during 0.x, so 0.4 hosts keep paying
   forms) controls the whole context. `config/services/commerce.php` is loaded last and returns before
   registering any service when it is `false`, so the core aliases above stay in place; the Commerce
   controllers are left out of `yiggle_form_wizard.routing.module_directories`, so no payment route exists; and
   `CommerceAdmin` is not registered, so the admin shows no payment or discount views. `CommerceFeature` is the single runtime answer to "does commerce play a
   part here" for admin, export, mails, webhooks and templates; templates ask `form_wizard_commerce_enabled()`.

4. **Two lifecycles.** A submission's `SubmissionStatus` (`submitted`, `awaiting_payment`, `completed`,
   `cancelled`) is independent of its payment attempts' `PaymentStatus` in `Commerce`. The only coupling is the
   completion gate: Commerce holds a submission as `awaiting_payment` and completes or cancels it when the
   payment settles. See `docs/developer/architecture.md`.

5. **Data survives the switch.** Switching Commerce off does not drop tables or columns. Price fields stored
   earlier still render and complete without a payment; a payment mode stored on a form is ignored while
   Commerce is off.

```mermaid
flowchart LR
    subgraph core[Core]
        Submission -->|asks| Gate[CompletionGateInterface]
        Form -->|asks| Price[PriceCalculatorInterface]
        Gate -.default.-> Direct[DirectCompletionGate]
        Price -.default.-> Null[NullPriceCalculator]
    end
    subgraph Commerce[Commerce, when enabled]
        PaymentCompletionGate
        PriceCalculator
    end
    Gate -.replaced by.-> PaymentCompletionGate
    Price -.replaced by.-> PriceCalculator
```

## Consequences

*Positive.* A forms-only site installs, configures and operates the bundle without knowing payments exist: no
provider keys, no payment routes, no payment tabs, columns or amounts in mails and webhooks. Payment code can
change without touching the submission flow. A host can hold submissions for something other than payment by
replacing the same gate.

*Negative.* Every commerce touchpoint in the core needs a port and a neutral default, which costs an interface
and a class where a direct call would do. Commerce's website UI still builds on `Submission\UserInterface`, the
one allowed exception in `deptrac.php`. Because the default stays `true` in 0.x, forms-only hosts must switch it
off themselves until the default changes in a major release.

## Alternatives considered

- **A separate commerce bundle.** Rejected for now: it would need its own release cycle, configuration tree
  and migrations for a part that shares the submission table and admin screens. The context boundary keeps that
  split possible later.
- **Feature flags inside core classes.** Rejected: `if ($commerceEnabled)` spread through the core is how the
  coupling started; one switch at wiring time keeps disabled code out of the container.
- **Drop payments.** Rejected: paid registrations are a primary use case of existing hosts.
- **Grow into a webshop (cart, orders, products).** Rejected: other Sulu and Symfony packages do that; the
  bundle stays focused on forms, mails and payment of one submission.

## Affected contexts

`Commerce` (all layers); the ports in `Form\Application` and `Submission\Application`; `config/services/commerce.php`.

## Enforcement

- `composer deptrac` (`deptrac.php`): no core context lists `Commerce` in `$contextRules`, so any core use of a
  `Commerce` class fails the build.
- `tests/Functional/Commerce/CommerceDisabledFunctionalTest.php` (kernel
  `tests/Kernel/CommerceDisabledTestKernel.php`) asserts the container has no commerce services, the payment
  routes do not exist, and a form with an earlier price field completes without payment.
- `tests/Functional/Commerce/CommercePaidFlowFunctionalTest.php` keeps the enabled path working end to end.
