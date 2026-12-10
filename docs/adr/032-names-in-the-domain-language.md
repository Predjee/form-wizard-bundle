# ADR 032: Name types, Twig functions and makers in the domain language

## Status

Accepted (2026-12-10). Carries out point 5 of [ADR 030](030-target-architecture-before-1-0.md) as its step 3, and
moves the end of the names from before the rename ([ADR 023](023-one-package-with-catalog-and-shop.md)) from 2.0
to 1.0.

## Context

The bundle started as a form wizard, and its names still said so after the rename to Yiggle Hive: `WizardForm`,
`WizardSubmission`, `#[AsWizardFieldType]`, `WizardRuntime`, the Twig functions `form_wizard()` and `yw_*()`, the
makers `make:wizard-*` and the Twig component `<twig:FormWizard>`. A multi-step flow is one way to fill in a form,
not what the domain is about, and Catalog and Shop will build on the same types. 0.6 already renames the namespace
for hosts, so renaming the types now costs hosts one Rector run instead of two.

## Decision

1. **Types.** The `Wizard` prefix is dropped from every type: `Form`, `Step`, `Field`, `StepField`, `Submission`,
   `FormInterface`, `SubmissionInterface`, `#[AsFieldType]`, `FieldTypeHandlerInterface`, `AbstractFieldTypeHandler`,
   `SubmissionCreatedEvent`, `SubmissionCompletedEvent`, `PaymentInitiatedEvent`, `PaymentFailedEvent`,
   `CompleteSubmission`. Where the prefix stood for the website flow, the name says so: `WizardRuntime` is
   `SubmissionFlow`, `WizardFlowType` is `SubmissionFlowType`, `WizardController` is `SubmissionFlowController`,
   `WizardQuery` is `SubmissionFlowQuery`. The `Submission\UserInterface\WizardMount` namespace is `FormMount`.
2. **Twig.** Functions start with `hive_`: `hive_form()`, `hive_form_locale()`, `hive_shows_receipt()`,
   `hive_commerce_enabled()`, `hive_order_notices()`, `hive_class()`, `hive_width_class()`, `hive_heading()`,
   `hive_page_template()`, `hive_form_attributes()`, `hive_captcha()`. The component is `<twig:HiveForm>`.
3. **Makers** are `make:hive-field-type`, `make:hive-form-kind`, `make:hive-option-source`,
   `make:hive-order-line-source` and `make:hive-payment-provider`.
4. **What keeps its name.** Tables, routes and their names, URL and session parameters, translation keys, CSS
   classes, Stimulus identifiers, template paths, form theme blocks and the posted field names (`wizard_flow[…]`):
   stored data, links in mails already sent, host template overrides and the website scripts depend on them. The
   renamed form types pin their block prefix for that reason.
5. **Compatibility until 1.0.** `FormWizardNames::MOVED` maps every renamed type a 0.5 host could use (`@api` in
   0.5, plus the two entities named in host configuration) to its new name; the Rector set `rector/hive-rename.php`
   reads the same map. `FormWizardNames::OLD_TWIG_FUNCTIONS` maps the old Twig function names, which
   `OldTwigFunctionNames` resolves as an undefined-function callback with a deprecation. The component and the makers
   get no bridge: the component is one tag in a page template, the makers are run by hand. Every name from before
   Yiggle Hive is removed in 1.0, so hosts never carry an alias into the stable API.
6. **Data.** Sulu stores the form class in per-form permissions (`se_access_controls.entityClass`); the 0.6 migration
   moves both the 0.5 name and the name of an earlier 0.6 build to `Form`.

## Consequences

*Positive.* The code reads in the language editors and hosts use, and new contexts do not inherit the old product
name. Hosts migrate once, with Rector for PHP and deprecations for Twig.

*Negative.* `FormInterface`, `FormFactoryInterface` and `Form` share short names with Symfony Form types; a class that
needs both imports one under an alias. Form theme blocks and posted field names still say `wizard`, which a reader
of the templates has to accept until a major release can change them together with the scripts.

## Alternatives considered

- **Keep the `Wizard` prefix until 1.0.** Every later rename would be a second migration for hosts, against
  ADR 030.
- **Prefix with `Hive` (`HiveForm`, `HiveSubmission`).** Repeats the vendor in every name inside `Yiggle\Hive\`; kept
  only where the name leaves PHP (Twig functions and the component), where it avoids clashes with other bundles.
- **Rename block prefixes and posted field names too.** Would break every host template override and the website
  scripts for no gain in the PHP model.
