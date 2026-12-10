# Own data on forms and submissions

> **Who is this for:** developers who store extra data on forms or submissions and edit or list it in the Sulu admin.
> **What you will know:** where to keep own data next to a form or submission, how to add admin fields and list
> columns.

| `@api` type | Role |
|-------------|------|
| `Form\Domain\Repository\FormRepositoryInterface`, `Submission\Domain\Repository\SubmissionRepositoryInterface` | Read forms and submissions. |
| `Form\Application\Admin\Settings\FormSettingsSectionInterface` | A section of your own on a form settings tab: fields, availability and storage (autoconfigured). |
| `Form\Application\Admin\FormListColumnInterface`, `Submission\Application\Admin\SubmissionListColumnInterface` | Add values to the admin lists (autoconfigured). |

## Keep your data in an entity of your own

The bundle's entities are final: you do not extend them or add columns to their tables. Store your data in an entity
of your own that refers to the form or submission by its uuid, so it survives bundle updates and its migrations
stay yours.

```php
// src/Entity/FormCostCenter.php
namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'app_form_cost_center')]
class FormCostCenter
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'form_uuid', length: 36)]
        private string $formUuid,
        #[ORM\Column(name: 'cost_center', length: 32)]
        private string $costCenter,
    ) {
    }

    public function getCostCenter(): string { return $this->costCenter; }
    public function changeTo(string $costCenter): void { $this->costCenter = $costCenter; }
}
```

Delete your rows when a form is removed for good, for example in a listener on the form's removal, or give the
column a foreign key to `hive_forms.uuid` with `ON DELETE CASCADE` in your migration.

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
    public function __construct(
        private FormCostCenterRepository $costCenters,
        private EntityManagerInterface $entityManager,
    ) {
    }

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

    public function read(FormInterface $form): array
    {
        return ['costCenter' => $this->costCenters->find($form->getUuid())?->getCostCenter()];
    }

    public function write(FormInterface $form, array $payload): void
    {
        if (! \array_key_exists('costCenter', $payload)) {
            return;
        }

        $costCenter = \is_string($payload['costCenter']) && $payload['costCenter'] !== '' ? $payload['costCenter'] : null;
        $stored = $this->costCenters->find($form->getUuid());
        match (true) {
            $costCenter === null && $stored !== null => $this->entityManager->remove($stored),
            $costCenter === null => null,
            $stored !== null => $stored->changeTo($costCenter),
            default => $this->entityManager->persist(new FormCostCenter($form->getUuid(), $costCenter)),
        };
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
  stored value for a missing key, and the caller flushes. Throw `InvalidFormDefinition` for a readable 422. Pass
  `stepId` and `fieldId` (and `row` for a field inside a repeatable group) when the problem belongs to one part of the
  form: the 422 then carries a `location` and the visual builder links the message to that step or field.

**A summary sentence.** A section that is rarely changed can also implement
`FormSettingsSummaryInterface` ([ADR 017](../../adr/017-admin-follows-editor-tasks.md)). `summary()` returns a
`SettingsSummary` with a translation key in the `admin` domain and its parameters, or `null` when there is nothing to
say. Write the message in ICU format in plain words, without technical terms:

```php
public function summary(FormInterface $form): ?SettingsSummary
{
    $code = $this->costCenters->find($form->getUuid())?->getCostCenter();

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

A summary that needs the editor's attention passes a third argument, the key of a warning in the `admin` domain that
takes the same parameters: `new SettingsSummary($key, $parameters, 'app.cost_center.missing')`. The form overview
then lists that warning, linked to the section, so it says the same as the tab's *Needs attention* mark.

The same sentence is used by the settings index and by the form overview. The settings document recomputes it
while the editor types only when the section registers a client formula in the admin JavaScript
(`settingsSectionRegistry.add('app.cost_center', { summary: (data, server) => … })`); otherwise it shows the
server's sentence as last saved. The interface is optional, so a section
without it keeps working.

**A section for administrators.** Call `technical()` in `build()` for a section only administrators change, such as
a connection to another system. The *Settings* tab lists it apart, under *For administrators*, and draws it quieter.

**Collapsed sections are retired.** Every section shows open on the settings document (ADR 024), so `collapsed()` is
deprecated and does nothing; call `technical()` for a section meant for administrators. The `fw_section_toggle` field
type draws nothing and payload keys starting with `_open_` are still stripped before `write()`; both go in 2.0.

**Replacing or removing a bundle section.** Decorate its service with your own section that keeps the same `key()`;
return `false` from `isAvailable()` to remove it. `bin/console debug:container --tag=yiggle_hive.admin.settings_section`
lists the service ids.

Host XML with the keys `hive_form_settings`, `hive_form_emails`, or `hive_form_payment` is not read: the bundle's loader
answers those keys before Sulu's XML loader. The bundle tests run this setup in
`tests/Kernel/ExtendedModelTestKernel.php`.

## Own columns in the admin lists

Add values to the forms list with a `Form\Application\Admin\FormListColumnInterface` service and to the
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
final readonly class CostCenterListColumn implements FormListColumnInterface
{
    public function __construct(
        private FormCostCenterRepository $costCenters,
    ) {
    }

    public function columns(FormInterface $form): array
    {
        return ['costCenter' => $this->costCenters->find($form->getUuid())?->getCostCenter()];
    }
}
```
