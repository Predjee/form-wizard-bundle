# ADR 016: Define every form settings section, admin list and admin form in PHP

## Status

Accepted (2026-12-02)

Replaces points 5 and 6 of [ADR 015](015-settings-screens-for-editors.md); its other points stay.

## Context

The form settings tabs (*Settings*, *Emails*, *Payment*, *Integrations*) are built from three mechanisms that each
own part of one section:

- **XML form metadata** (`config/forms/fw_form_details.xml`, `fw_form_email.xml`, `fw_form_payment.xml`) describes
  tabs, sections, fields, help text and `visibleCondition`.
- **Form metadata visitors** change that XML after loading: `CommerceFormMetadataVisitor` hides payment mails
  without `Commerce`, `MailConditionMetadataVisitor` and `MailTemplateMetadataVisitor` add mail fields.
- **Data mappers** read and write the values: `FormSettingsMapper` for `Form`, and `WizardFormAdminSectionInterface`
  implementations for other contexts and hosts (`PaymentSettingsAdminSection`, `PaymentMailsAdminSection`).

A context that owns a setting therefore spreads it over an XML file in `config/forms/`, a visitor and a mapper. A
host that adds one field needs to know Sulu's XML merge by form key, which section the bundle's XML happens to use,
and the bundle's section interface (`docs/developer/extending/own-data.md`). Optional contexts (ADR 009) hide their
fields by changing metadata after the fact instead of leaving them out.

Constraints:

- No schema change and no change to stored values or admin payload keys ([ADR 012](012-bundle-owned-migrations.md)).
- Before 1.0 a BC break in an extension point is acceptable when UPGRADE.md shows the rewrite; stored data is not.
- Admin JavaScript stays plain JavaScript without a separate build ([ADR 013](013-frontend-assets-per-context.md)).
- Editors' UX rules from ADR 015 (tasks, help lines, basic before advanced, positive switches) stay.

## Decision

1. **One extension point: a settings section.** Every section on a form settings tab is a service implementing the
   `@api` interface `Form\Application\Admin\Settings\FormSettingsSectionInterface` (tag
   `yiggle_form_wizard.admin.settings_section`, added to every autoconfigured implementation). One class holds
   everything about one section:
   - static `key()`: unique id, prefixed by its owner (`form.general`, `commerce.payment`, `app.cost_center`); the
     part after the first dot names the section on its tab;
   - static `payloadKeys()`: the top-level admin payload keys the section reads and writes;
   - `tab()`: the tab it belongs to (constants on `FormSettingsTab`; a host may use its own tab key);
   - `position()`: order within the tab, in steps of 100 so others can slot in between;
   - `isAvailable()`: whether the section exists in this installation (for example `Commerce` enabled);
   - `build(SettingsSectionBuilder $section)`: title, help line and fields;
   - `read(WizardFormInterface $form): array` and `write(WizardFormInterface $form, array $payload): void`: the
     values, including derived switches (ADR 015, point 5, unchanged in substance).
2. **The bundle uses the same extension point.** All bundle sections are implementations of that interface in the
   context that owns them, under `<Context>/Infrastructure/Sulu/Settings/` because some choices come from Sulu-side
   providers: `Form` (general, registering, after sending, privacy, advanced), `Mail` (sender, branding, admin mail,
   customer mail), `Commerce` (payment, payment texts, discount codes, payment mails) and `Webhook` (webhooks).
   There is no second way for bundle code. A field that only exists with an optional context is left out by the
   section that builds it (the receipt switches of the mail sections), never hidden afterwards.
3. **Fields through a small builder, not Sulu metadata classes.** `SettingsSectionBuilder` (`@api`, in `Form`
   Application) offers the field kinds the screens use (text, text area, rich text, number, email, url, link,
   date and time, color, image, switch, checkbox, select, single select, blocks, custom field type) plus `colspan`,
   `required`, help text, `visibleWhen()` / `visibleIf()`, choices from a list or a service. It records plain
   definitions (`SettingsField`, `SettingsBlockType`, `SettingsFieldOption`), because the Application layer may
   not use Sulu. `SettingsMetadataFactory` (`Form` Infrastructure) is the only class that turns them into Sulu
   metadata, so a Sulu upgrade changes one place. Custom Sulu field types (webhook card, sentence editors) are used
   through the builder's custom field kind.
4. **One loader builds the tabs.** `SettingsFormMetadataLoader` (`Form`, Infrastructure, tag
   `sulu_admin.form_metadata_loader`) serves the form key of each tab (`hive_form_<tab>`) from the available sections
   in `position()` order. `isAvailable()` depends on installation and configuration only, never on the current user,
   because Sulu caches form metadata; per-user permission stays on the tab view (`*Admin` classes) and on the write.
5. **One payload, checked keys.** `FormSettingsSections` (`@internal`, replaces `WizardFormAdminSections`) merges
   `read()` results into the form resource and hands the raw payload to every `write()`. Two sections claiming the
   same payload key or the same `key()` fail at container compile time (`SettingsSectionKeysPass`, after decoration)
   with a message naming both services; that is why both methods are static. Two sections with the same name on
   one tab fail when the tab is loaded.
   The form editor's typed input and resource keep only `id`, `title`, `steps` and `revision`; every other value
   belongs to a section, which checks the types in the raw payload itself and keeps the stored value for a missing
   key.
6. **Replacing or removing a bundle section** uses Symfony service decoration of that section's service (its class
   name). No extra configuration keys.
7. **Removed:** the settings XML files (`fw_form_details.xml`, `fw_form_email.xml`, `fw_form_payment.xml`),
   `WizardFormAdminSectionInterface`, `WizardFormAdminSections` and the visitors that only patched those forms.
   `hive_form_add.xml` (title only) and `hive_form_steps.xml` (builder) were left as XML at first; point 8 moved them.
8. **Every other admin list and form follows the same pattern** (FW-949). A list is an `AdminListInterface` service
   (`key()`, `build(AdminListBuilder)`), a form that is not a settings tab an `AdminFormInterface` service (`key()`,
   `build(AdminFormBuilder)`, with the field kinds of point 3), both `@api` in `Form\Application\Admin\Metadata`,
   autoconfigured, and implemented by the context that owns the screen (`FormsList`, `SubmissionsList`,
   `DiscountCodeForm`, ...). `AdminLists` (list metadata loader and field descriptor factory, so the forms list
   controller reads its Doctrine field descriptors from the same definition) and `AdminFormMetadataLoader` serve
   them before Sulu's XML loaders; `AdminListMetadataFactory` and `SettingsMetadataFactory` are the only classes
   that know Sulu's metadata. A list that depends on an optional context leaves its columns out itself
   (`SubmissionsList` without Commerce) instead of a list visitor. Duplicate keys fail at container compile time
   (`AdminMetadataKeysPass`); a host replaces or extends a list or form by decorating its service. The bundle ships
   no `config/lists/` or `config/forms/` and no longer adds them to Sulu's directories.

```mermaid
flowchart LR
    subgraph Contexts
        F[Form sections]
        M[Mail sections]
        C[Commerce sections<br/>isAvailable: Commerce on]
        W[Webhook sections]
        H[Host sections]
    end
    F & M & C & W & H -->|tag| Loader[SettingsFormMetadataLoader<br/>build via SettingsSectionBuilder]
    Loader --> Tabs[Sulu form metadata<br/>hive_form_settings, hive_form_emails, ...]
    F & M & C & W & H -->|tag| Sections[FormSettingsSections<br/>read / write]
    Sections <--> Resource[Form admin resource payload]
    Sections --> Tables[(fw_* tables, unchanged)]
```

A host section:

```php
final readonly class CostCenterSection implements FormSettingsSectionInterface
{
    public static function key(): string { return 'app.cost_center'; }
    public static function payloadKeys(): array { return ['costCenter']; }
    public function tab(): string { return FormSettingsTab::SETTINGS; }
    public function position(): int { return 950; }
    public function isAvailable(): bool { return true; }

    public function build(SettingsSectionBuilder $section): void
    {
        $section->title('app.cost_center.title')->help('app.cost_center.help');
        $section->text('costCenter', 'app.cost_center.code')->colspan(6);
    }

    public function read(WizardFormInterface $form): array { /* ... */ }
    public function write(WizardFormInterface $form, array $payload): void { /* ... */ }
}
```

## Consequences

*Positive.* A setting lives in one class in the context that owns it: fields, help, availability and storage
together, typed and unit-testable. Hosts extend the admin with the same interface the bundle uses and need no Sulu
XML knowledge. Optional contexts leave their sections out instead of hiding them afterwards. Payload key clashes are
caught at build time instead of silently overwriting each other.

*Negative.* BC break for hosts: a `WizardFormAdminSectionInterface` implementation or an XML override of
`fw_form_details` / `fw_form_email` / `fw_form_payment` must be rewritten as a section (UPGRADE.md shows the
before/after; stored data does not change). The builder is bundle code to maintain and must grow when a section needs
a Sulu field option it does not cover yet; the custom field kind is the escape hatch meanwhile. Field layout is no
longer readable in one XML file; the metadata parity test and the user guide take over that role. Point 8 adds a
second BC break: a host list or form XML with a bundle key (typically an extra column on `hive_forms_list`) becomes a
decorator of the bundle's list or form.

## Alternatives considered

- **Keep XML and add a PHP extension point for hosts only.** Rejected: leaves two mechanisms, and the bundle would
  not use the extension point it asks hosts to use, so it would drift.
- **Keep XML, visitors and `WizardFormAdminSectionInterface`, only document them better.** Rejected: one setting
  stays spread over three places, and hosts still need Sulu's merge-by-key behaviour.
- **Build sections directly with Sulu's `FormMetadata`/`FieldMetadata` classes.** Rejected: verbose, and every Sulu
  change to those classes would hit every section, including hosts' sections.
- **A custom React settings application.** Rejected in ADR 015 for the same reasons: duplicates Sulu's save, dirty
  state, validation and permissions.

## Affected contexts

`Form` (interfaces, builders, loaders, `FormSettingsSections`, its own sections, lists and forms; Application and
Infrastructure), `Mail`, `Webhook` (their sections), `Commerce` (its sections, list and form), `Submission` and
`Processing` (their lists), `Shared` (none expected).

## Enforcement

- Unit tests: two sections with the same `key()` or payload key fail container compilation
  (`SettingsSectionKeysPassTest`); every bundle section is tagged in a Sulu host and the `Commerce` ones only with
  `Commerce` (`SettingsSectionsRegistrationTest`).
- Metadata parity test (`tests/Integration/Form/SettingsFormMetadataParityTest.php`): every tab's generated metadata
  matches a fixture captured from the XML before the switch (property names, types, `visibleCondition`, sections).
- `tests/Functional/Form/FormRoundTripFunctionalTest.php`: stored values identical after a save through every tab.
- The ADR 005 test keeps `FormSettingsSectionInterface` and `SettingsSectionBuilder` `@api` and their implementations
  `@internal`.
- Admin metadata parity test (`tests/Integration/Form/AdminMetadataParityTest.php`): every list's metadata and field
  descriptors and every form's metadata and schema match a fixture captured from the XML before FW-949;
  `AdminMetadataKeysPassTest` covers duplicate keys.
- Code review: no new `config/lists/*.xml` or `config/forms/*.xml`, and no metadata visitor on the bundle's own lists
  and forms; a test cannot tell a deliberate exception from a regression here.
