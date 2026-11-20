# Codex handoff: bundle work after the host project's design-system migration

Read `AGENTS.md` first. All its rules apply: one commit per ticket on the current branch, English Conventional Commits, never push, `composer qa` green, CHANGELOG/UPGRADE updated, admin UX rule for non-technical editors.

## Context

The host project (Avond4Daagse Klazienaveen) moved from Webpack Encore + Bootstrap to AssetMapper + Tailwind v4 + Twig Components (no Node in the website build). It consumes this bundle through a Composer **path repository** (`../yiggle-form-wizard-bundle`), locked at `0215981` on branch `roadmap` (`v0.4.2` + 28 commits). **That commit is not on any remote branch yet**; the project's CI checks the bundle out at the locked commit, so the user must push `roadmap` before the next deploy.

What the host project currently does to use the bundle (this is what the tickets below should make unnecessary):
- Does **not** load `assets/styles/form_wizard.css`; it styles everything itself.
- Maps `vendor/yiggle/form-wizard-bundle/assets/controllers` manually in `config/packages/asset_mapper.yaml` and registers the controllers by hand in `assets/bootstrap.js` (including `condition`, which was missing).
- Overrides these templates in `templates/bundles/YiggleFormWizardBundle/`: `form/wizard_theme`, `components/wizard/variants/card|inline`, `_header`, `_fields`, `_actions`, `_sidebar`, `_receipt`, `_receipt_mobile_body`, `_summary_details`, `_success`, `_payment_result`, `streams/receipt/update`, `streams/validation/field`, `payment/retry`.
- Relies on these JS hooks, which must stay stable: `.yw-field` (+ `--valid`/`--invalid`), `.yw-errors` with id `{id}_errors`, `fieldset.yw-field[data-required-group]`, `data-yw-condition*`, `data-yw-repeatable-*`, choice inputs inside their `<label>`.

## Recommended order

1. **FW-401** Release `v0.5.0` (unblocks the host's CI and deploys).
2. Existing tickets **FW-303** and **FW-304**, if still wanted.
3. **FW-501 → FW-503** Export with filters (backend/admin only; can run in parallel with the host's redesign).
4. **FW-402 → FW-405** Theme-agnostic frontend. Start these **after the host project confirms its redesigned form markup**, because they change the templates the project overrides.

---

## FW-401 Release v0.5.0 and distribution

- Move `[Unreleased]` in CHANGELOG to `[0.5.0]` (it contains BC breaks, so this is a minor bump under 0.x). Add a matching `UPGRADE.md` section (schema changes, rebuild the Sulu admin).
- Document the versioning policy in `CONTRIBUTING.md`: in 0.x a minor bump may break BC, a patch never does; 1.0 after FW-405.
- README: install from GitHub as a VCS repository (`https://github.com/Predjee/form-wizard-bundle`, `require "yiggle/form-wizard-bundle": "^0.5"`), with a note on `COMPOSER_AUTH` for a private repository, and keep the path repository only as an optional local-development setup.
- Create the annotated tag `v0.5.0` locally. The user pushes the branch and the tag.

**Acceptance:** `composer qa` green; tag exists; README describes VCS install and local path-repo development.
**Host follow-up (not in this repo):** switch the host's `composer.json` to the VCS repository at `^0.5` and remove the bundle checkout + `COMPOSER_MIRROR_PATH_REPOS` from its `.github/workflows/_deploy.yml`.

## FW-501 Shared submission filter

- One immutable filter DTO (form, period, submission status, payment status, field-value filters) used by **both** the Sulu admin submission list and the export, so list and export always show the same rows.
- Repository method that applies the filter with indexed columns only where possible; field-value filters on the JSON data must be validated against the form's field definitions (no arbitrary paths).
- First inventory the current `SubmissionCsvExporter` and the admin list builder and describe the gap in the commit summary.

## FW-502 Streamed, configurable export

- Stream CSV rows (no full result set in memory); keep `CsvCellSanitizer`.
- Per form: choose and order columns (fields by label, plus reference, date, status, payment status, total). Default = current behaviour.
- Optional XLSX only if it can be streamed without a heavy dependency; otherwise document why not in an ADR.

## FW-503 Filterable fields and admin filters

- Field type handlers declare whether they are filterable and with which filter kind (text, choice, date, range, boolean) through the handler interface or a new optional interface.
- Filters in the admin submission list, labelled for editors (no machine names, operators read as words, see the admin UX rule). The export button takes over the active filters.
- Tests: filter combinations, empty values, multiple-choice fields, repeatable groups, payment status.

---

## FW-402 Zero-config asset registration

- The bundle registers its Stimulus controllers for AssetMapper itself (prepend `framework.asset_mapper.paths`, and a `controllers.json`/package metadata that StimulusBundle picks up), so a host needs no `asset_mapper.yaml` path and no manual `app.register()` calls. Verify that `condition` is registered.
- No Node build in the bundle for frontend assets (the Sulu admin build under `assets/admin` is separate and stays).

**Acceptance:** a fresh host with AssetMapper + StimulusBundle gets working wizard controllers after `composer require` only.

## FW-403 Theme switch

- Config `yiggle_form_wizard.theme: default|none` (default `default`, BC). `default` outputs the bundle stylesheet; `none` outputs nothing, for hosts with their own design system.
- README: how to let Tailwind scan the bundle templates (`@source "../../vendor/yiggle/form-wizard-bundle/templates";`, symlinked path repositories included).

## FW-404 Template fixes found by the host project

1. Remove inline `style` (`--yw-col`, progress width, `display:none` around `form_rest`); use classes, `data-*` and the `hidden` attribute.
2. `aria-describedby` points at one stable container id `{id}_errors` instead of per-error ids (`_errorN`); stream responses target that same id.
3. Server-side field validation over Turbo Streams only works when a `{id}_errors` element already exists (`replace` on a missing target does nothing): always render an (empty) container, or use an append action.
4. `_widget_inner` defaults to a non-existent `variants/minimal`: fix the default.
5. The step title is an `h1` inside pages that already have one: make the heading level configurable, default `h2`.
6. Receipt markup is duplicated between the sidebar and the stream: one partial.
7. `payment/retry` is a standalone page with hardcoded colours: render it inside the host layout (configurable base template) without inline colours.
8. The mobile receipt uses a checkbox hack: use `<details>`/`<summary>`.
9. `_content.html.twig` looks unused: remove it or document its use.

Add functional tests for 2 and 3 and list any changed template block names as BC breaks.

## FW-405 Small, overridable templates and a documented markup contract

- Split the wizard templates into small blocks/partials: `_step`, `_progress`, `_fields`, `_actions`, `_summary`, `_receipt`, `_payment`, `_success`.
- Document the stable contract in `docs/extension-points.md`: template names, Twig blocks, CSS hook classes and `data-yw-*` attributes that JS depends on (list above). Anything not documented there may change.
- Goal: the host can restyle by overriding a few small blocks (ideally only class names) instead of copying whole templates. Compare with the host's override list above and report which overrides become unnecessary.
