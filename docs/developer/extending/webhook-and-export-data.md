# Webhook keys and export columns

> **Who is this for:** developers who send their own data along with a submission to a webhook receiver or a
> spreadsheet.
> **What you will know:** how to add keys to the webhook payload and columns to the submission export.

| `@api` type | Role |
|-------------|------|
| `Notification\Application\Webhook\Payload\WebhookPayloadContributorInterface` | Keys of the `submission` object and top-level sections of the webhook payload (autoconfigured). |
| `Submission\Application\Export\SubmissionExportColumnsInterface` | Columns of the submission export, after the fixed columns and before the answers (autoconfigured). |

The bundle uses the same interfaces: with payments switched on, pricing adds `currency`, `totalCents` and `receipt`
to the payload, and payments add `paymentStatus` and the *Payment status* column.

## Webhook payload

`submissionFields()` returns keys added to `submission` after `status`; `sections()` returns top-level sections after
`answers`. Return the same keys for every submission, with `null` where there is no value, so receivers see a stable
document. Keys must not clash with the bundle's (see [Integrations](../../user/integrations.md)).

```php
// src/HiveForm/CrmWebhookContributor.php
<?php

declare(strict_types=1);

namespace App\HiveForm;

use App\Crm\CrmContactRepository;
use Yiggle\Hive\Notification\Application\Webhook\Payload\WebhookPayloadContributorInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

final readonly class CrmWebhookContributor implements WebhookPayloadContributorInterface
{
    public function __construct(private CrmContactRepository $contacts)
    {
    }

    public function submissionFields(SubmissionInterface $submission): array
    {
        return ['crmContactId' => $this->contacts->idFor($submission->getUuid())];
    }

    public function sections(SubmissionInterface $submission): array
    {
        return [];
    }
}
```

## Export columns

`headers()` returns the translated headers for a form, or an empty list when the form has none of your columns.
`cells()` receives a whole export batch, so look up what you need once per batch, and returns per submission uuid a
cell for each header.

```php
// src/HiveForm/CrmExportColumns.php
<?php

declare(strict_types=1);

namespace App\HiveForm;

use App\Crm\CrmContactRepository;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Export\SubmissionExportColumnsInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

final readonly class CrmExportColumns implements SubmissionExportColumnsInterface
{
    public function __construct(private CrmContactRepository $contacts)
    {
    }

    public function headers(FormInterface $form): array
    {
        return ['CRM contact'];
    }

    public function cells(FormInterface $form, array $submissions): array
    {
        $ids = $this->contacts->idsFor(array_map(static fn (SubmissionInterface $submission): string => $submission->getUuid(), $submissions));

        $cells = [];
        foreach ($submissions as $submission) {
            $cells[$submission->getUuid()] = ['CRM contact' => $ids[$submission->getUuid()] ?? ''];
        }

        return $cells;
    }
}
```
