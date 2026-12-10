# Mails

> **Who is this for:** developers who add mails for own lifecycle states or give mails their own design.
> **What you will know:** how to register lifecycle mail types, add mail templates and set the mail design tokens.

| `@api` type | Role |
|-------------|------|
| `Notification\Application\Mail\Type\LifecycleMailTypeProviderInterface` | Contributes lifecycle mail types (autoconfigured). |
| `Form\Domain\Mail\LifecycleMailTypeInterface` | One mail type: its key and whether it is delayed. |
| `Notification\Application\Mail\Port\SubmissionMailerInterface` | Sends the confirmation and notification mails of a submission. |

## Lifecycle mails

Status mails come from `Notification\Application\Mail\Type\LifecycleMailTypeProviderInterface` (autoconfigured). Each provider yields `Form\Domain\Mail\LifecycleMailTypeInterface` objects with `key()` and `isDelayed()`, and decides with `appliesToSubmission($type, $submission)` whether one of its mails still fits when it is about to be sent. The commerce module registers `payment_failed`, `payment_reminder` and `payment_refunded` (sent once per refund); implement a provider to add mails for your own lifecycle states.

```php
// src/FormWizard/ApprovalMails.php
<?php

declare(strict_types=1);

namespace App\FormWizard;

use Yiggle\Hive\Form\Domain\Mail\LifecycleMailTypeInterface;
use Yiggle\Hive\Notification\Application\Mail\Type\LifecycleMailTypeProviderInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

final readonly class ApprovalMails implements LifecycleMailTypeProviderInterface
{
    public function mailTypes(): iterable
    {
        yield new class implements LifecycleMailTypeInterface {
            public function key(): string
            {
                return 'approval_pending';
            }

            public function isDelayed(): bool
            {
                return false;
            }
        };
    }

    public function appliesToSubmission(LifecycleMailTypeInterface $type, WizardSubmissionInterface $submission): bool
    {
        return $submission->getStatus() === SubmissionStatus::AwaitingPayment;
    }
}
```

The key is stored in the form's mail settings and in the sent-mail log, so never change it. A delayed mail waits for
the number of hours set on the form.

## Mail templates

Register extra designs editors can pick per form with `yiggle_hive.mail.templates`, or override the default
template; both are described in [Configuration](../../user/configuration.md#look-of-the-mails). Overridden
templates receive the variables listed there.

## Mail design tokens

Mails need inline styles, so the template takes every color, the font and the radii from tokens instead of a stylesheet. Set them to your design system:

```yaml
yiggle_hive:
    mail:
        brand_color: '#a3c644'      # top bar, button, links (per form overridable in the admin)
        theme:
            text: '#0f172a'
            body: '#475569'
            muted: '#64748b'
            subtle: '#94a3b8'
            border: '#e2e8f0'
            border_strong: '#cbd5e1'
            background: '#f8fafc'
            surface: '#ffffff'
            on_brand: '#ffffff'
            font_family: 'Inter, Arial, sans-serif'
            radius_lg: 16
            radius_md: 10
            radius_sm: 6
```

Only hex colors, plain font names and pixel radii (0–40) are accepted; anything else falls back to the default. Templates get them as `branding.theme`.
