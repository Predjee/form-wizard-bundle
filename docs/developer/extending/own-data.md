# Own data on forms and submissions

> **Who is this for:** developers who store extra data on forms or submissions and edit or list it in the Sulu admin.
> **What you will know:** how to replace the form and submission entities, add admin fields and add list columns.

| `@api` type | Role |
|-------------|------|
| `Form\Domain\Model\BaseWizardForm`, `Submission\Domain\Model\BaseWizardSubmission` | Base classes your entities extend. |
| `Form\Domain\Model\WizardFormFactoryInterface`, `Submission\Domain\Model\WizardSubmissionFactoryInterface` | Create instances of the configured class. |
| `Form\Application\Admin\WizardFormAdminSectionInterface` | Reads and writes your fields in the form admin (autoconfigured). |
| `Form\Application\Admin\WizardFormListColumnInterface`, `Submission\Application\Admin\SubmissionListColumnInterface` | Add values to the admin lists (autoconfigured). |

## Replace the entity

The bundle ships default form and submission entities. To store your own data, **extend `BaseWizardForm` or
`BaseWizardSubmission`; do not implement `WizardFormInterface` or `WizardSubmissionInterface` yourself**. The base classes carry the
mapping, invariants and relations the bundle relies on.

```php
// src/Entity/WizardForm.php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\FormWizardBundle\Form\Domain\Model\BaseWizardForm;

#[ORM\Entity]
#[ORM\Table(name: 'fw_forms')] // keep the bundle table, add your columns to it
class WizardForm extends BaseWizardForm
{
    #[ORM\Column(name: 'cost_center', length: 32, nullable: true)]
    private ?string $costCenter = null;

    public function getCostCenter(): ?string { return $this->costCenter; }
    public function setCostCenter(?string $costCenter): void { $this->costCenter = $costCenter; }
}
```

Submissions work the same way with `Submission\Domain\Model\BaseWizardSubmission` and table `fw_submission`.

```yaml
# config/packages/yiggle_form_wizard.yaml
yiggle_form_wizard:
    objects:
        form:
            model: App\Entity\WizardForm
        submission:
            model: App\Entity\WizardSubmission
```

- The bundle resolves `WizardFormInterface` / `WizardSubmissionInterface` to your class for Doctrine and unmaps
  its own default entity, so only your class maps the table. Generate a migration for your columns.
- Create instances through `WizardFormFactoryInterface` / `WizardSubmissionFactoryInterface`, never with `new`
  on the bundle classes. Type-hint the interfaces; check `instanceof` your class where you need your fields.
- `objects.{form,submission}.repository` takes a service id implementing the repository interface, if you need
  your own queries. Extend the bundle repository rather than rewriting it.
- The default configuration needs no change and no migration.

## Own settings fields in the form admin

The form settings tab is the Sulu form `fw_form_details` (the email tab is `fw_form_email`). Sulu merges forms
with the same key, so add a form XML with that key in a directory Sulu reads; your items appear below the bundle
sections.

```yaml
# config/packages/sulu_admin.yaml
sulu_admin:
    forms:
        directories:
            - '%kernel.project_dir%/config/forms'
```

```xml
<!-- config/forms/fw_form_details.xml -->
<?xml version="1.0" ?>
<form xmlns="http://schemas.sulu.io/template/template"
      xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
      xsi:schemaLocation="http://schemas.sulu.io/template/template http://schemas.sulu.io/template/form-1.0.xsd">
    <key>fw_form_details</key>
    <properties>
        <section name="accounting">
            <meta><title>Accounting</title></meta>
            <properties>
                <property name="costCenter" type="text_line" colspan="6">
                    <meta><title>Cost center</title></meta>
                </property>
            </properties>
        </section>
    </properties>
</form>
```

The form admin API reads and writes those fields through a `Form\Application\Admin\WizardFormAdminSectionInterface`
service (autoconfigured). `read()` returns fields merged into the form resource; `write()` takes them from the raw
payload, the caller flushes. Throw `InvalidWizardDefinition` for a readable 422. Pass `stepId` and `fieldId` (and
`row` for a field inside a repeatable group) when the problem belongs to one part of the form: the 422 then carries a
`location` and the visual builder links the message to that step or field.

```php
final readonly class CostCenterAdminSection implements WizardFormAdminSectionInterface
{
    public function read(WizardFormInterface $form): array
    {
        return ['costCenter' => $form instanceof WizardForm ? $form->getCostCenter() : null];
    }

    public function write(WizardFormInterface $form, array $payload): void
    {
        if ($form instanceof WizardForm && \array_key_exists('costCenter', $payload)) {
            $form->setCostCenter(\is_string($payload['costCenter']) && $payload['costCenter'] !== '' ? $payload['costCenter'] : null);
        }
    }
}
```

Clear the admin cache after adding the XML (`bin/adminconsole cache:clear`). The bundle tests run this setup in
`tests/Kernel/ExtendedModelTestKernel.php`.

## Own columns in the admin lists

Add values to the forms list with a `Form\Application\Admin\WizardFormListColumnInterface` service and to the
submissions list with a `Submission\Application\Admin\SubmissionListColumnInterface` service (both autoconfigured).
The submissions hook gets a whole page at once, so it can load its data in one query; it returns the fields per
submission uuid. Declare the matching `<property>` in a list XML with the key `fw_forms_list` or `fw_submissions_list`.

```php
final readonly class CostCenterListColumn implements WizardFormListColumnInterface
{
    public function columns(WizardFormInterface $form): array
    {
        return ['costCenter' => $form instanceof WizardForm ? $form->getCostCenter() : null];
    }
}
```
