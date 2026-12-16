# ADR 038: Measure every contract from release to release, and stabilise one context group per release

## Status

Accepted (2026-12-11); point 5 superseded by [ADR 045](045-invoices-and-customer-account-get-their-own-release.md)
(2026-12-14). Supersedes point 7 of [ADR 023](023-one-package-with-catalog-and-shop.md) (the release
order). Amends [ADR 012](012-bundle-owned-migrations.md) (*one migration per release*) and refines
[ADR 030](030-target-architecture-before-1-0.md) (*breaks are explicit*).

## Context

During 0.6 every change was written against the previous commit: CHANGELOG and UPGRADE.md lines for states that
were never tagged, deprecations promised "until 2.0" for code that existed for a week, and guarded steps in the 0.6
migration for databases of earlier 0.6 builds. The 0.6 docs grew per work session instead of describing the release.

At the same time 0.6 shipped most of a shop (prices, VAT regimes, invoices, refunds, discount codes, about 40% of the
PHP code) while the forms, the part projects use now, were never declared final. Catalog and Shop were planned for
0.7 and 0.8; a CRM, which makes the product complete, had no place before 1.0.

## Decision

1. **Everything after the last tag is a draft.** No BC note, deprecation, alias or adapter is written between
   commits. A ticket renames, moves or removes freely; a break exists only between two tags.
2. **The release documents describe *last tag → HEAD*.** CHANGELOG `[Unreleased]`, UPGRADE.md and the docs always
   describe the difference between the last released tag and the current code, in current names. A ticket rewrites
   the affected lines instead of appending; a thing that did not exist in the last tag never appears as changed or
   fixed. `DocNamesTest` fails when these documents name a class or type that does not exist.
3. **One migration per release, from the previous release.** The release's migration takes a database of the
   previous tag to HEAD and nothing else. A schema change in a ticket rewrites it; steps for databases of untagged
   builds are not written. Development databases are reset to a backup of the previous release and migrated again.
   Guards stay where a host database of the previous release may already differ (ADR 012 point 2).
4. **Stability per context.** A context is *stable*: its `@api` changes only at a release, with an UPGRADE.md step
   (after 1.0 only in a major release). Or it is *experimental*: shipped and working, off by default, its `@api`
   types also tagged `@experimental`, and changed at any release. A stable `@api` type never names an experimental
   one. `PublicApiTest` enforces both.
5. **One context group becomes stable per release:**

   | Release | Becomes stable | Contexts |
   |---------|----------------|----------|
   | 0.6 | Forms | `Shared`, `Form`, `Submission`, `Upload`, `Notification`, `Processing` |
   | 0.7 | Money for forms | `Pricing`, `Discount`, `Tax`, `Payment`, `Ordering` |
   | 0.8 | Catalog | `Catalog` |
   | 0.9 | Shop | `Shop` |
   | 0.10 | CRM | `Crm` |
   | 1.0 | Everything frozen | all; the BC check covers every `@api` type |

   Catalog, Shop and CRM start with definitions written with the maintainer before any code.
6. **Release checklist.** `composer bc-check` against the previous tag lists the breaks; every one has its
   UPGRADE.md step. UPGRADE.md and the docs are reviewed as a whole. The migration runs on a database of the previous
   release (`MySqlMigrationTest`, `UpgradedDatabaseFunctionalTest`) and on a real site.

```mermaid
flowchart LR
    T0[tag v0.N] --> W[tickets: drafts, rewrite docs and migration] --> T1[tag v0.N+1]
    T0 -. bc-check, UPGRADE.md, migration .-> T1
```

## Consequences

*Positive.* Docs, CHANGELOG and migration stay small and true to git; hosts read one upgrade path per release. A
release promises only what has been used, and each part of Hive gets a release of its own to settle.

*Negative.* A development database cannot follow a draft migration; it is reset to the previous release instead. A
host that tries a draft build accepts that the next draft may not migrate.

## Enforcement

`PublicApiTest` (stable never names experimental; money `@api` types carry `@experimental`), `DocNamesTest` (names in
the docs exist), `MySqlMigrationTest` and `UpgradedDatabaseFunctionalTest` (the migration from the
previous tag), `composer bc-check` at the release. Points 1 and 2 are also rules in `CLAUDE.md`, checked on every diff.

## Alternatives considered

- *Keep writing BC notes per ticket.* Produces documents about states nobody ran and promises for code a week old.
- *Leave the money contexts out of 0.6.* A step back for sites that already take payments; experimental keeps the
  code shipping without promising its contract.
- *CRM after 1.0.* Would freeze the forms and shop contracts before the people behind them are modelled.
