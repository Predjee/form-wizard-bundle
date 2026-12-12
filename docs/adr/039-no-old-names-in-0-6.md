# ADR 039: Leave no name of the form wizard in 0.6, also not outside PHP

## Status

Accepted (2026-12-11). Supersedes point 4 of [ADR 032](032-names-in-the-domain-language.md) (*what keeps its name*).

## Context

ADR 032 renamed the PHP types, Twig functions and makers, but kept every name outside PHP: URLs and route names,
headers, form theme blocks and posted field names, template paths and variables, CSS classes, translation keys, a
field type key and config defaults still say `wizard`, `fw` or `yw`. The reasons were host template overrides,
website scripts and links in mails already sent.

Before 1.0 every host-visible break lands in 0.6 ([ADR 030](030-target-architecture-before-1-0.md)), and a contract
is measured from tag to tag ([ADR 038](038-release-based-contracts.md)). A host of 0.5 already rewrites its
namespace, bundle class, configuration and admin package; renaming the rest now costs one more UPGRADE step, renaming
it after 0.6 a second migration. The links that leave the site, a pay-later link in a mail and the webhook URL a
payment provider stores per payment, only matter for payments open while upgrading.

## Decision

1. **Every name says Hive or what it is.** Outside the namespace of the released migrations
   (`Yiggle\FormWizardBundle\Migrations`, which `doctrine_migration_versions` matches) no name in `src`, `assets`,
   `config`, `templates` or `translations` contains `wizard`, `fw` or `yw`.
2. **Website.** URLs under `/_hive/`, route names `hive_*`, webhook headers `X-Hive-*`, form theme blocks and posted
   field names `hive_*` (`hive_flow[…]`), CSS classes and element ids `hive-*` in `assets/styles/hive.css`, template
   paths `…/flow/…`, translation keys `…submission.flow.*`. The form in a template is `hiveForm` and its id `formId`,
   as `form` is the Symfony form view there.
3. **Stored names.** The field type key `wizard_repeatable_group` becomes `repeatable_group`; the release migration
   rewrites it. The default upload directory becomes `var/hive_uploads`; UPGRADE.md says to move the files or to
   set `uploads.directory` to the old path. Files left behind stay on disk until moved.
4. **No second path.** Old URLs, route names, block prefixes and template paths get no alias. UPGRADE.md says to
   upgrade when no payment is open; a pay-later link in a mail sent before the upgrade stops working.

## Consequences

*Positive.* A host and a contributor meet one product name; no later release breaks templates, styles or scripts for
a name.

*Negative.* Every host template override, form theme, stylesheet and script that targets the bundle's markup moves
in 0.6. A payment open during the upgrade is not confirmed by its provider and needs a manual check.

## Alternatives considered

- **Keep the names outside PHP (ADR 032 point 4).** Leaves two names in the product for good, or a second break
  later.
- **Keep the old pay and webhook paths until 1.0.** Protects payments open during the upgrade only, at the price of
  a compatibility path ADR 030 rules out; the upgrade can be timed instead.

## Affected contexts

all

## Enforcement

`tests/Unit/Shared/OldNamesTest.php` fails on `wizard`, `fw` or `yw` in a tracked file under `src`, `assets`,
`config`, `templates` and `translations`, outside the released migrations' namespace.
