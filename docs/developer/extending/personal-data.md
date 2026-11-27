# Personal data

> **Who is this for:** developers who store personal data next to a submission and must include it in privacy requests.
> **What you will know:** how to add a section to the personal-data overview and export.

| `@api` type | Role |
|-------------|------|
| `Submission\Application\Privacy\PersonalDataSectionInterface` | One section of the overview and export (autoconfigured). |

`yiggle:form-wizard:personal-data` shows and exports what other contexts store for a submission through `Submission\Application\Privacy\PersonalDataSectionInterface` (autoconfigured): `key()` for the JSON export, `label()` and `summarize()` for the overview table, `export()` for the data. The commerce module adds the payment attempts.

```php
// src/FormWizard/CrmPersonalData.php
<?php

declare(strict_types=1);

namespace App\FormWizard;

use App\Crm\CrmContactRepository;
use Yiggle\FormWizardBundle\Submission\Application\Privacy\PersonalDataSectionInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

final readonly class CrmPersonalData implements PersonalDataSectionInterface
{
    public function __construct(private CrmContactRepository $contacts)
    {
    }

    public function key(): string
    {
        return 'crm';
    }

    public function label(): string
    {
        return 'CRM contact';
    }

    public function summarize(WizardSubmissionInterface $submission): string
    {
        return $this->contacts->findBySubmission($submission->getUuid())?->getEmail() ?? '-';
    }

    public function export(WizardSubmissionInterface $submission): array
    {
        return $this->contacts->findBySubmission($submission->getUuid())?->toArray() ?? [];
    }
}
```

Deleting a submission through the command removes the bundle's data only; delete your own rows in a Doctrine
listener on the submission entity. How editors run the command is in
[Submissions](../../user/submissions.md#personal-data-requests).
