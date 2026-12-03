# Contributing

> **Who is this for:** anyone sending a change to this bundle.
> **What you will know:** how to set up, which checks must pass and how a change is shaped.

## Setup

- PHP 8.4 (production target; do not use PHP 8.5-only syntax even if you run 8.5 locally)
- Composer 2
- Node.js, only for the JavaScript tests

```bash
composer install
composer qa
```

`composer qa` runs ECS, composer-dependency-analyser, Rector (dry run), deptrac, PHPStan, PHPUnit and the Node tests. Every
one must be green. Run a single one with `composer cs`, `deps`, `rector-check`, `deptrac`, `analyse`, `test` or `test-js`;
`composer cs-fix` fixes coding standard issues.

Two checks are not part of `composer qa`:

- `composer smoke-no-dev` boots the bundle without dev packages. Run it after changing autoloading, service wiring or
  optional dependencies.
- The migration test needs MySQL. Point `FW_TEST_MYSQL_URL` at an empty database
  (`mysql://root:root@127.0.0.1:3306/fw_bundle_migration_test?serverVersion=8.0.32&charset=utf8mb4`); without it the
  test is skipped locally. CI always runs it.

## How a change is shaped

- **Architecture.** Code lives in a bounded context under `src/<Context>/{Domain,Application,Infrastructure,UserInterface}`.
  `deptrac.php` holds the rules; read [`docs/developer/architecture.md`](docs/developer/architecture.md) and the
  [ADRs](docs/adr/README.md) before moving code between contexts or layers. A change that breaks an ADR needs a new ADR.
- **Public API.** Every type is marked `@api` or `@internal` ([ADR 005](docs/adr/005-public-api-boundary.md)). Changing
  an `@api` signature is a BC break: list it in `CHANGELOG.md` and `UPGRADE.md`.
- **Database.** Schema changes ship as a new migration in `migrations/`. Never edit a released migration.
- **Language.** Everything in the repository is English. User-facing text goes into `translations/*.en.yaml` and
  `translations/*.nl.yaml`, always both.
- **Tests.** Unit tests for logic, a functional test for HTTP flows. Condition logic exists in PHP and JavaScript: change
  both and add a case to `tests/Fixtures/condition-cases.json`.
- **Docs.** Update the page that describes the behaviour, following [`docs/CONVENTIONS.md`](docs/CONVENTIONS.md), and add a
  `CHANGELOG.md` line.

## Versioning

From 1.0 the bundle follows [semantic versioning](https://semver.org).

- **Patch** (1.0.x): bug fixes only.
- **Minor** (1.x.0): new features and deprecations. An `@api` type, method, configuration option, route or
  translation key keeps working; a deprecation triggers a notice and names its replacement.
- **Major** (x.0.0): removes what was deprecated and may break the `@api` surface. Every break is listed in
  `UPGRADE.md`.
- `@internal` types may change in any release ([ADR 005](docs/adr/005-public-api-boundary.md)).
- A new migration may ship in a minor release, but never one that loses data; released migrations are never
  edited.

`composer bc-check` compares the `@api` surface with the latest release and runs in CI; outside a major release it
must pass.

## Commits

One commit per ticket, English [Conventional Commits](https://www.conventionalcommits.org) with the ticket as scope:

```text
feat(FW-123): short summary in the imperative
```

Types: `feat`, `fix`, `refactor`, `test`, `docs`, `ci`, `chore`. A ticket split into parts uses a letter suffix
(`FW-123a`). Without a ticket, leave the scope out or name the context (`fix(Mail): ...`).
