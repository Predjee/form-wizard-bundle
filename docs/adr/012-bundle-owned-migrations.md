# ADR 012: Ship the schema as bundle migrations with explicit column names and keep Doctrine behind repository interfaces

## Status

Accepted (2026-11-27). Amended (2026-12-02): one exception for Sulu's `se_permissions`, see point 5.
Amended (2026-12-04): why the mapping uses attributes and not XML, see [Amendment](#amendment-attribute-mapping).
Amended (2026-12-11) by [ADR 038](038-release-based-contracts.md): the release migration starts at the previous tag; no
steps for databases of untagged builds.

## Context

Up to 0.4 the bundle shipped entity mappings only; hosts created the tables with `doctrine:migrations:diff`.
The result depended on the host's naming strategy (camelCase columns on Doctrine's default, snake_case on the
underscore strategy), every host owned a slightly different migration, and an upgrade that moves data (payment
attempts, statuses) could not be shipped at all.

Hosts can also replace models (`yiggle_form_wizard.objects`, [ADR 008](008-extension-model.md)), run MySQL or
MariaDB on shared hosting, and must be able to install fresh or upgrade from v0.4.2 with the same command.

## Decision

1. **The bundle owns its migrations.** `migrations/` holds them under the namespace
   `Yiggle\FormWizardBundle\Migrations`; the bundle prepends that path to `doctrine_migrations.migrations_paths`
   when DoctrineMigrationsBundle is registered, so a host mapping for the namespace still wins and no recipe is needed.
   Hosts run `doctrine:migrations:migrate` and never diff the bundle tables.

2. **A baseline and guarded upgrades.** `Version20260401000000` is the v0.4.2 schema and is skipped when
   `fw_forms` exists. Every later migration checks what the database already has before each step, so one path
   serves a fresh install, a v0.4.2 host on either naming strategy and a host that created part of the schema
   itself (`Version20261125120000` renames camelCase columns, adds what is missing, moves data, then drops old
   columns). Table specs are declared through `Shared\Infrastructure\Doctrine\Migration\MigrationSchema`, and
   every statement goes through `addSql()` so `--dry-run` and `--write-sql` show it.

3. **Explicit names in the mapping.** Every `#[ORM\Column]` and `#[ORM\JoinColumn]` of the bundle's models
   names its column (`name: 'created_at'`), and tables, indexes and foreign keys are named, so the schema is the
   same on every naming strategy and matches the migrations. Mappings are attribute mappings prepended per
   context (`config/prepend/*.php`); `ResolveTargetEntitiesPass` resolves the aggregate interfaces to the
   configured models.

4. **Doctrine stays in Infrastructure.** Aggregates are loaded and stored through repository interfaces in each
   context's `Domain\Repository` (`WizardFormRepositoryInterface`, `WizardSubmissionRepositoryInterface`,
   `WebhookAttemptRepositoryInterface`, the Commerce repositories); read models and logs the application needs
   are ports in `Application` (`SentMailLogInterface`, `SubmissionAdminQueryInterface`,
   `ProcessingQueryInterface`). Implementations live in `<Context>\Infrastructure\Doctrine`. Domain models may
   carry mapping attributes, nothing more of Doctrine.

5. **Bundle migrations touch only the bundle's tables (`hive_*`, `fw_*` before 0.6), with two exceptions.** The
   0.6 migration carries existing role permissions over to the security contexts of [ADR 006](006-security-model.md)
   (amendment "permissions per task") by inserting rows into Sulu's `se_permissions`: the new contexts for every role
   with the matching form permissions, and export for every role with view on submissions; it only adds missing rows.
   The same migration renames what Sulu stored under the bundle's old names (ADR 023): security contexts in
   `se_permissions`, `ac_activities` and `tr_trash_items`, resource keys in `ac_activities`, `tr_trash_items` and
   `re_references`, and the default form class in `se_access_controls`. Each step is skipped when its Sulu table does
   not exist. No other migration writes a table the bundle does not own.

### Amendment: attribute mapping

Sulu's own packages map their entities with XML in `config/doctrine/`. The bundle maps with `#[ORM\*]` attributes
on the domain models instead, for three reasons:

- **The mapping stays next to the field.** Point 3 makes every column name explicit; reviewing a model against
  its migration means reading one file, not a PHP class and an `.orm.xml` side by side.
- **It is Symfony's default.** `type: attribute` needs no extra files or naming conventions, and
  hosts know it from their own entities.
- **Point 4 still holds.** Attributes are metadata only: domain models depend on no Doctrine behaviour, and
  loading and storing stays behind the repository interfaces.

*For hosts that extend models ([ADR 008](008-extension-model.md), point 4).* `BaseWizardForm` and
`BaseWizardSubmission` are `#[ORM\MappedSuperclass]`. A host's model extends one and maps its own fields in
whatever style its own mapping uses (attributes or XML); Doctrine merges the superclass mapping either way, and
`ReplacedModelMetadataListener` keeps the bundle tables. A host never reads, copies or overrides a bundle mapping
file, so the mapping style is not part of the `@api` promise.

*Moving to XML later.* It would take one `.orm.xml` file per entity under `config/doctrine/<Context>/`, the
`orm.mappings` prepends in `config/prepend/*.php` switched to `type: xml` with the new directories, and the
attributes removed from the models. The schema stays the same, so no migration is needed, and hosts are not
affected as long as the `Base*` classes stay mapped superclasses. `MySqlMigrationTest` would prove the switch.
It is not done now because it changes nothing for hosts or editors and splits every model over two files.

### Amendment: one migration per release

A host migrates from one release to the next in a single run, so migrations that only record the order work was done
in add files and tests without adding a step a host can stop at. From 0.6 on a release ships at most one new
migration, named after the release (`Version20261215120000` takes a 0.5.0 database to 0.6):

- Until the release is tagged, a change to the schema changes that migration instead of adding one.
- It takes the schema and data of the previous release straight to the new one, without a guard per step: a run
  that fails halfway (MySQL does not roll back DDL) is undone by restoring the backup taken before the upgrade, and
  databases of untagged builds are reset to the previous release (ADR 038). It skips a database that is already on
  the new release.
- A released migration is never edited or merged; new migrations use the namespace `Yiggle\Hive\Migrations`, released
  ones keep `Yiggle\FormWizardBundle\Migrations` so `doctrine_migration_versions` keeps matching.
- It has no `down()`: a release that moves data is not folded back; the backup taken before the upgrade is the way
  back.

```mermaid
flowchart TD
    Migrate[doctrine:migrations:migrate] --> Has{fw_forms exists?}
    Has -->|no| Baseline[Version20260401000000 creates v0.4.2 schema]
    Has -->|yes| Skip[baseline skipped]
    Baseline --> Upgrade[Version20261125120000: 0.5]
    Skip --> Upgrade
    Upgrade --> Release[Version20261215120000: 0.6]
    Release --> Steps[each step guarded: add, move data, rename to hive_*]
    Steps --> Mapping[schema equals ORM mapping]
```

## Consequences

*Positive.* Every host gets the same schema; upgrades that move data ship with the release; a fresh install and
an upgrade are tested against the ORM mapping. Application code can be tested without a database.

*Negative.* Every mapping change needs a hand-written, guarded migration and a test, and the explicit names make
attributes longer. A host that replaces a model and adds columns writes its own migration for those columns.
Guards make migrations longer than a generated diff.

## Alternatives considered

- **Keep `migrations:diff` in the host.** Rejected: schemas drift per host and data moves cannot be shipped.
- **Require the underscore naming strategy.** Rejected: hosts on Doctrine's default would have to change their
  own tables; explicit names cost nothing at runtime.
- **One migration per release without guards.** Rejected: hosts that already created part of the 0.5 schema, or
  installed fresh after the baseline, would fail halfway.
- **Doctrine repositories injected directly.** Rejected: ties application code to the ORM and makes the
  `@api` repository contracts depend on Doctrine's API.
- **XML mapping in `config/doctrine/`, as in Sulu's packages.** Rejected for now: see the amendment "attribute
  mapping"; the switch stays possible without a schema change or BC break.

## Affected contexts

All contexts with persistence: `Form`, `Submission`, `Mail`, `Webhook`, `Processing`, `Commerce`; `Shared`
(`MigrationSchema`, `ResolveTargetEntitiesPass`); `migrations/`.

## Enforcement

- `tests/Integration/Migration/MySqlMigrationTest.php`: a fresh install, a v0.4.2 database and a v0.5.0 database
  all end equal to the ORM mapping; the v0.5.0 rows stay byte-identical and running the migrations twice changes
  nothing. Fixtures: `tests/Fixtures/Migration/v0.4.2-mysql.sql` and `v0.5.0-mysql.sql` (dumped from a v0.5.0 install;
  its header says how). Add a dump here when a release changes the schema.
- `tests/Functional/Shared/UpgradedDatabaseFunctionalTest.php`: on the upgraded v0.5.0 database every form saves
  unchanged through the admin API and takes a new submission on the website, the paid form through the fake
  provider; earlier submissions, payments, mails and webhook attempts stay as they were.
- CI runs both on MySQL 8.0 and MariaDB 10.11 on every leg (`HIVE_TEST_MYSQL_URL`).
- `tests/Integration/Migration/Version20261125120000Test.php` and `Version20261215120000Test.php`: the data moves
  of each release migration, a partly migrated database, re-running is skipped.
- Review: a pull request that adds a file to `migrations/` while the release migration is still unreleased changes
  that one instead.
- `tests/Functional/Shared/NamingStrategyFunctionalTest.php`: the schema is the same on the default and the
  underscore naming strategy, so a missing explicit name fails.
- `composer deptrac` (`deptrac.php`): `Domain` and `Application` may use only Doctrine's mapping, DBAL types and
  collections, not the entity manager.
