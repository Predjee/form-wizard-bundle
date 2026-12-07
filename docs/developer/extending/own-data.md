# Own data on forms and submissions

> **Who is this for:** developers who store extra data on forms or submissions and edit or list it in the Sulu admin.
> **What you will know:** how to replace the form and submission entities, add admin fields and add list columns.

| `@api` type | Role |
|-------------|------|
| `Form\Domain\Model\BaseWizardForm`, `Submission\Domain\Model\BaseWizardSubmission` | Base classes your entities extend. |
| `Form\Domain\Model\WizardFormFactoryInterface`, `Submission\Domain\Model\WizardSubmissionFactoryInterface` | Create instances of the configured class. |
| `Form\Application\Admin\Settings\FormSettingsSectionInterface` | A section of your own on a form settings tab: fields, availability and storage (autoconfigured). |
| `Form\Application\Admin\WizardFormListColumnInterface`, `Submission\Application\Admin\SubmissionListColumnInterface` | Add values to the admin lists (autoconfigured). |

## Replace the entity

The bundle ships default form and submission entities. To store your own data, **extend `BaseWizardForm` or
`BaseWizardSubmission`; do not implement `WizardFormInterface` or `WizardSubmissionInterface` yourself**. The base classes carry the
mapping, invariants and relations the bundle relies on.

```php
// src/Entity/WizardForm.php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\Hive\Form\Domain\Model\BaseWizardForm;

#[ORM\Entity]
#[ORM\Table(name: 'hive_forms')] // keep the bundle table, add your columns to it
class WizardForm extends BaseWizardForm
{
    #[ORM\Column(name: 'cost_center', length: 32, nullable: true)]
    private ?string $costCenter = null;

    public function getCostCenter(): ?string { return $this->costCenter; }
    public function setCostCenter(?string $costCenter): void { $this->costCenter = $costCenter; }
}
```

Submissions work the same way with `Submission\Domain\Model\BaseWizardSubmission` and table `hive_submission`.

```yaml
# config/packages/yiggle_hive.yaml
yiggle_hive:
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

## Own settings in the form admin

Every section on a form settings tab is a `Form\Application\Admin\Settings\FormSettingsSectionInterface` service
([ADR 016](../../adr/016-settings-sections-in-php.md)); the bundle builds its own sections the same way. One class
holds the fields, when the section exists and how its values are stored. Implementing the interface is enough: it is
tagged through autoconfiguration, and no Sulu XML is needed.

```php
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsSectionInterface;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Application\Admin\Settings\SettingsSectionBuilder;

final readonly class CostCenterSection implements FormSettingsSectionInterface
{
    public static function key(): string
    {
        return 'app.cost_center';
    }

    public static function payloadKeys(): array
    {
        return ['costCenter'];
    }

    public function tab(): string
    {
        return FormSettingsTab::SETTINGS;
    }

    public function position(): int
    {
        return 950;
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('app.cost_center.title')->help('app.cost_center.help');
        $section->text('costCenter', 'app.cost_center.code')->colspan(6);
    }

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

- **`key()`** is unique and prefixed by its owner (`app.`); the part after the first dot names the section on its
  tab. **`payloadKeys()`** lists the top-level admin payload keys the section reads and writes. Both are static: the
  container build fails, naming both services, when two sections share a key or a payload key.
- **`tab()`** is `FormSettingsTab::SETTINGS`, `EMAILS` or `PAYMENT` (`INTEGRATIONS` is deprecated and no longer shown), or a key of your own: a tab `billing` is served
  as the Sulu form `hive_form_billing` for a form view you add in your own `Admin` class.
- **`position()`** orders the sections of a tab. The bundle's use steps of 100 (*Settings*: general 100,
  registering 200, after sending 300, privacy 400, advanced 500, connections 600; *Emails*: admin mail 100, customer
  mail 200, sender 300, branding 400; *Payment*: payment 100, texts 200, payment mails 250, discount codes 300).
- **`isAvailable()`** may depend on installation and configuration, never on the current user: Sulu caches form
  metadata. Check permissions on the tab view and in `write()`.
- **`build()`** adds the title, a one-line help text and the fields. `$section->colspan(6)` lets two short sections
  share a row; keep rich text, mail text and blocks at full width (ADR 017). Labels are translation keys in the `admin`
  domain. Field kinds: `text`, `textArea`, `richText`, `number`, `email`, `url`, `link`, `dateTime`, `color`,
  `image`, `switch`, `checkbox`, `singleSelect`, `select`, `blocks` (with `blockType()`) and `field()` for any other
  Sulu field type. Each field takes `colspan()`, `required()`, `help()`, `visibleWhen('aSwitch')`,
  `visibleIf('jexl condition')`, `choices([...])`, `choicesFrom(ServiceWithGetValues::class)` and `param()`.
- **`read()`** returns values merged into the form resource; **`write()`** takes them from the raw payload, keeps the
  stored value for a missing key, and the caller flushes. Throw `InvalidWizardDefinition` for a readable 422. Pass
  `stepId` and `fieldId` (and `row` for a field inside a repeatable group) when the problem belongs to one part of the
  form: the 422 then carries a `location` and the visual builder links the message to that step or field.

**A summary sentence.** A section that is rarely changed can also implement
`FormSettingsSummaryInterface` ([ADR 017](../../adr/017-admin-follows-editor-tasks.md)). `summary()` returns a
`SettingsSummary` with a translation key in the `admin` domain and its parameters, or `null` when there is nothing to
say. Write the message in ICU format in plain words, without technical terms:

```php
public function summary(WizardFormInterface $form): ?SettingsSummary
{
    $code = $form instanceof WizardForm ? $form->getCostCenter() : null;

    return new SettingsSummary('app.cost_center.summary', [
        'booked' => $code === null ? 'no' : 'yes',
        'code' => $code ?? '',
    ]);
}
```

```yaml
# translations/admin.en.yaml
app:
  cost_center:
    summary: '{booked, select, yes {Booked on cost center {code}} other {No cost center}}'
```

The same sentence is used by the settings index and by the form overview. The settings document recomputes it
while the editor types only when the section registers a client formula in the admin JavaScript
(`settingsSectionRegistry.add('app.cost_center', { summary: (data, server) => … })`); otherwise it shows the
server's sentence as last saved. The interface is optional, so a section
without it keeps working.

**A section for administrators.** Call `technical()` in `build()` for a section only administrators change, such as
a connection to another system. The *Settings* tab lists it apart, under *For administrators*, and draws it quieter.

**A collapsed section.** Call `collapsed()` in `build()` for a section editors rarely change; the *Settings* tab
shows every section open, the *Emails* and *Payment* tabs still collapse it. It starts closed and
shows its summary sentence with *Change*; its fields appear once the editor opens it, and it opens itself when a save
is refused for one of its `payloadKeys()`. Implement `FormSettingsSummaryInterface` as well, otherwise the closed
section says nothing about how it stands:

```php
public function build(SettingsSectionBuilder $section): void
{
    $section->title('app.cost_center.title')
        ->help('app.cost_center.info')
        ->collapsed();
    $section->text('costCenter', 'app.cost_center.label');
}
```

The open state travels as a payload key starting with `_open_`, which is reserved: the bundle strips it before any
section's `write()` sees the payload. Do not give a field of your own a name with that prefix.

**Replacing or removing a bundle section.** Decorate its service with your own section that keeps the same `key()`;
return `false` from `isAvailable()` to remove it. `bin/console debug:container --tag=yiggle_hive.admin.settings_section`
lists the service ids.

Host XML with the keys `hive_form_settings`, `hive_form_emails`, or `hive_form_payment` is not read: the bundle's loader
answers those keys before Sulu's XML loader. The bundle tests run this setup in
`tests/Kernel/ExtendedModelTestKernel.php`.

## Own columns in the admin lists

Add values to the forms list with a `Form\Application\Admin\WizardFormListColumnInterface` service and to the
submissions list response with a `Submission\Application\Admin\SubmissionListColumnInterface` service (both
autoconfigured). The submissions hook gets a whole page at once, so it can load its data in one query; it returns the
fields per submission uuid. The *Submissions* tab is an inbox, not a table, so those fields arrive in the response of
`GET /admin/api/hive/forms/{id}/submissions` but are not shown as columns. On the forms list, show a value as a column
by decorating the bundle's list service (key `hive_forms_list`; `bin/console debug:container
--tag=yiggle_hive.admin.list` lists the service ids) and adding it after the bundle's columns:

```php
#[AsDecorator('Yiggle\Hive\Form\Infrastructure\Sulu\Metadata\FormsList')]
final readonly class CostCenterFormsList implements AdminListInterface
{
    public function __construct(
        #[AutowireDecorated]
        private AdminListInterface $inner,
    ) {
    }

    public static function key(): string
    {
        return 'hive_forms_list';
    }

    public function build(AdminListBuilder $list): void
    {
        $this->inner->build($list);
        $list->column('costCenter', 'app.cost_center.code')->visible()->entityField('costCenter');
    }
}
```

`column()` takes a translation key (domain `admin`) and is hidden until the editor shows it; `visible()`,
`alwaysVisible()`, `searchable()`, `notSortable()`, `shrink()`, `type('datetime')`, `filter('date')` and
`filterOptions([...])` change that. `entityField()` only matters on the forms list, which reads the form entity with
Sulu's list builder; the other lists get their values from the column hooks above.

Every admin list and every admin form that is not a settings tab (`hive_form_add`, `hive_discount_code_details`) is a
service implementing `AdminListInterface` or `AdminFormInterface` (`Form\Application\Admin\Metadata`); replace or
extend one the same way. Host list or form XML with a bundle key is not read: the bundle's loaders answer first.

```php
final readonly class CostCenterListColumn implements WizardFormListColumnInterface
{
    public function columns(WizardFormInterface $form): array
    {
        return ['costCenter' => $form instanceof WizardForm ? $form->getCostCenter() : null];
    }
}
```
