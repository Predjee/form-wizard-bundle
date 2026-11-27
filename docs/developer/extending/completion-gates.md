# Completion gates

> **Who is this for:** developers who hold finished submissions until something else happens, such as an approval.
> **What you will know:** how the gate decides, how Commerce uses it, and how to replace or decorate it.

| `@api` type | Role |
|-------------|------|
| `Submission\Application\Completion\CompletionGateInterface` | The single decision: hold, start, report status. |
| `Submission\Application\Completion\CompletionStatus` | What `status()` returns for a held submission. |

## How the gate decides

The gate decides whether a finished wizard completes right away or is *held* until something else happens:

- `holds($wizard, $submission)` runs before the submission is stored. Return `true` to store it as `awaiting_payment` instead of `completed`.
- `start($wizard, $submission)` runs after a held submission is stored. Start what it waits for and return the URL to send the visitor to, or `null` to show the regular finish page.

Core aliases it to a gate that never holds. The commerce module aliases it to the payment gate, which holds a submission with a positive total on a form that takes payments and starts the payment. To hold submissions for something else (an approval, an external check), alias the interface to your own service and complete the submission later from your own code:

```yaml
# config/services.yaml
Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionGateInterface: '@App\FormWizard\ApprovalGate'
```

Replacing the alias replaces the payment gate too. To keep both, decorate the interface's service (`decorates:
Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionGateInterface`) and ask the inner gate first.

`status($submission)` refreshes and returns the state of a held submission; the retry page uses it.

## Commerce and the gate

Prices, payments, discount codes and VAT form an optional module ([ADR 009](../../adr/009-forms-core-commerce-optional.md)). It is on by default in 0.7; switch it off to use the bundle for forms and mails only:

```yaml
yiggle_form_wizard:
    commerce:
        enabled: false        # default true in 0.7, false from 1.0
        payment:              # only read when commerce is enabled
            mollie:
                api_key: '%env(MOLLIE_API_KEY)%'
            fake:
                enabled: ~    # null: only in debug mode
```

With commerce disabled the container has no payment, discount or pricing services, the payment routes are not registered, the Sulu admin hides the payment and discount tabs, price settings, discount code list, payment filters, export columns and dashboard widgets, mails and webhooks carry no amounts, and `form_wizard_commerce_enabled()` returns false. Price fields configured earlier still render and complete without a payment (everything is priced at zero). Use `form_wizard_commerce_enabled()` in overridden templates that show prices or a receipt.
