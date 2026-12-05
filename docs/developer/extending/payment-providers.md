# Payment providers

> **Who is this for:** developers connecting a payment service provider other than Mollie.
> **What you will know:** how to write and register a provider, which URLs it must use, and what the bundle guarantees around it.

Payment providers exist only when Commerce is enabled (`commerce.enabled: true`). Editors pick an enabled provider
per form on the payment tab.

| `@api` type | Role |
|-------------|------|
| `Commerce\Application\Payment\AsPaymentProvider` | Attribute that registers the provider under its alias (tag `AsPaymentProvider::TAG`). |
| `Commerce\Application\Payment\PaymentProviderInterface` | The contract: start an attempt, fetch its status. |
| `Commerce\Domain\Model\SubmissionPayment` | The attempt: amount, currency, submission, provider reference. |
| `Commerce\Domain\Model\PaymentStatus` | The status you map the provider's status to. |
| `Submission\Application\Security\ReturnUrlServiceInterface` | Signs the URL the visitor returns to. |

## 1. Generate the provider

```bash
bin/console make:wizard-payment-provider
```

## 2. Write the provider

```php
// src/FormWizard/AcmePayProvider.php
<?php

declare(strict_types=1);

namespace App\FormWizard;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\AsPaymentProvider;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Submission\Application\Security\ReturnUrlServiceInterface;

#[AsPaymentProvider(self::ALIAS)]
final readonly class AcmePayProvider implements PaymentProviderInterface
{
    public const string ALIAS = 'acme';

    public function __construct(
        private HttpClientInterface $acmeClient,
        private UrlGeneratorInterface $urls,
        private ReturnUrlServiceInterface $returnUrls,
    ) {
    }

    public function isEnabled(): bool
    {
        return true;
    }

    public function startPayment(SubmissionPayment $payment): ?string
    {
        $submission = $payment->getSubmission();
        $returnUrl = $submission->getReturnUrl();
        if ($returnUrl === null) {
            return null;
        }

        $response = $this->acmeClient->request('POST', '/payments', ['json' => [
            'amount' => $payment->getAmountCents(),
            'currency' => $payment->getCurrency(),
            'description' => $submission->getForm()->getTitle(),
            'redirect_url' => $this->returnUrls->buildSignedFinalUrl($returnUrl, $submission->getUuid(), $submission->getForm()->getUuid()),
            'webhook_url' => $this->urls->generate('fw_wizard_payment_webhook', ['provider' => self::ALIAS], UrlGeneratorInterface::ABSOLUTE_URL),
        ]])->toArray();

        $payment->setProviderReference((string) $response['id']);

        return (string) $response['checkout_url'];
    }

    public function fetchStatus(string $transactionId): PaymentStatus
    {
        $status = $this->acmeClient->request('GET', '/payments/' . rawurlencode($transactionId))->toArray()['status'] ?? null;

        return match ($status) {
            'paid' => PaymentStatus::Completed,
            'pending' => PaymentStatus::Pending,
            'canceled' => PaymentStatus::Cancelled,
            'expired' => PaymentStatus::Expired,
            'refunded' => PaymentStatus::Refunded,
            'failed' => PaymentStatus::Failed,
            default => PaymentStatus::Open,
        };
    }
}
```

Configure the scoped client (`framework.http_client.scoped_clients.acme.client`) with the provider's base URL and API
key; `isEnabled()` may return `false` when the key is missing, which hides the provider in the admin.

## The contract

- **Alias.** It is part of the webhook URL and stored with every payment. Never change it once payments use it.
  Two providers with the same alias fail the container build.
- **`startPayment()`** creates the attempt at the provider and returns the checkout URL. Store the provider's id
  with `setProviderReference()`: the webhook and the return page find the attempt by it. Throw when the provider
  refuses: the bundle marks the attempt `failed`, dispatches `WizardPaymentFailedEvent` and shows the failure page
  with a retry.
- **`fetchStatus()`** returns the provider's current status. Throw on API errors instead of guessing: the webhook
  then answers 500 and the provider retries, rather than a paid submission being marked failed.
- **Webhook.** The provider posts to `fw_wizard_payment_webhook` (`/wizard/webhook/{provider}`) with the transaction
  id as `id` in the form body, the query or a JSON body. The bundle never trusts the request: it calls
  `fetchStatus()` and applies the result.
- **Return.** Send the visitor back to the signed URL from `buildSignedFinalUrl()`. The return page also calls
  `fetchStatus()`; URL parameters never mark a payment paid.

## Refunds

Implement `RefundingPaymentProviderInterface` as well to let editors refund from the admin. Without it the admin
offers no refund for your provider's payments and points the editor to your dashboard instead.

```php
public function refund(SubmissionPayment $payment, Money $amount, string $idempotencyKey): ProviderRefund
{
    $response = $this->acme->request('POST', '/payments/' . $payment->getProviderReference() . '/refunds', [
        'headers' => ['Idempotency-Key' => $idempotencyKey],
        'json' => ['amount' => $amount->cents, 'currency' => $amount->currency],
    ])->toArray();

    return new ProviderRefund($response['id'], match ($response['status']) {
        'succeeded' => RefundStatus::Refunded,
        'failed', 'cancelled' => RefundStatus::Failed,
        default => RefundStatus::Pending,
    });
}

public function fetchRefundStatus(SubmissionPayment $payment, string $refundReference): RefundStatus
{
    // Same mapping, for the refund the provider calls back about.
}
```

- **The amount** is worked out by the bundle from the stored order lines, never by the provider or the browser.
- **The idempotency key** is the same when the bundle retries a refund it could not deliver. Pass it on, so a retry
  never sends money twice. Throw when the provider cannot be reached: the refund stays pending and is sent again.
- **Status.** Return `Pending` while the money is on its way. The bundle asks `fetchRefundStatus()` again when your
  webhook calls `/wizard/webhook/{provider}` for the payment; only `Refunded` issues the credit note and the mail.

## What the bundle guarantees

- Every attempt is a new `SubmissionPayment`; a retry never overwrites an earlier one.
- Status changes follow `PaymentStatus::canTransitionTo()`: a completed attempt only moves to refunded, a refunded
  one never moves. Repeated webhooks and returns complete a submission once and send its mails once.
- A webhook for another provider's attempt answers 404 before any API call; an unknown reference answers 200 and is
  logged.

The lifecycle around the attempt is in [Architecture](../architecture.md#payment-lifecycle). Try the flow locally
with the fake provider, see [Configuration](../../user/configuration.md#testing-payments-locally).
