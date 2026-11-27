# Events

> **Who is this for:** developers who react to new submissions and payments, for example to push them to a CRM.
> **What you will know:** which events the bundle dispatches, what they carry and how to listen safely.

To send every submission to another system without code, editors can configure a webhook per form instead, see
[Webhooks](../../user/building-forms.md#webhooks).

The bundle dispatches these events with Symfony's event dispatcher. All are `@api`, live in `<Context>/Domain/Event`
and are dispatched synchronously, after the state they describe is saved ([ADR 002](../../adr/002-domain-events.md)).

| Event | Dispatched | Payload |
|-------|------------|---------|
| `Submission\Domain\Event\WizardSubmissionCreatedEvent` | Once per submission, right after it is stored; before mails, webhooks and payment start | `form`, `submission` (status `completed` or `awaiting_payment`), `payload` (submitted data as entered) |
| `Submission\Domain\Event\WizardSubmissionCompletedEvent` | Once per submission, when it reaches `completed`: right after it is stored when nothing holds it, or when its payment completes | `wizard`, `submission` |
| `Commerce\Domain\Event\WizardPaymentInitiatedEvent` | Per payment attempt (also retries), just before the user is redirected to the provider | `form`, `submission`, `paymentUrl`, `payment` |
| `Commerce\Domain\Event\WizardPaymentFailedEvent` | When *starting* a payment attempt fails; the error is rethrown after the listeners ran | `wizard`, `submission`, `error`, `payment` (null when no attempt was created, e.g. no places left) |

A payment the provider later reports as failed or expired does not dispatch an event; the submission stays
`awaiting_payment` and the payment-failed status mail covers it.

```php
// src/EventListener/PushToCrm.php
namespace App\EventListener;

use App\Message\SyncSubmissionToCrm;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Event\WizardSubmissionCompletedEvent;

#[AsEventListener]
final readonly class PushToCrm
{
    public function __construct(private MessageBusInterface $bus)
    {
    }

    public function __invoke(WizardSubmissionCompletedEvent $event): void
    {
        $this->bus->dispatch(new SyncSubmissionToCrm($event->submission->getUuid()));
    }
}
```

Listeners run inside the request (or the payment webhook): an exception breaks it. Dispatch a Messenger message for
anything slow or failure-prone, as above. Do not change and save the submission from a listener.

The full list, with whether a listener can stop the flow, is in [Reference](../reference.md#events).
