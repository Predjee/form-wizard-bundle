# ADR 023: Ship forms, commerce, an own PIM and a shop as switchable slices of one package, Yiggle Hive

## Status

Accepted (2026-12-07). Amends [ADR 019](019-order-in-core-shop-in-bridge-product-in-pim.md): its points on the PIM
and the bridge are replaced, its order, tax, invoice, refund and availability decisions stay.
Point 7 superseded by [ADR 038](038-release-based-contracts.md) (2026-12-11).

## Context

- **Real demand, hacked today.** Sites sell products now. Projects model them as Sulu articles of a *product* type and
  keep a cart as article references in the session. There are no own tables, no variants, no typed or translatable
  product attributes, and nothing a cart, a checkout or an order can rely on.
- **ADR 019 put the product in `sulu/product-bundle` and the shop in a separate bridge package.** The product bundle has
  no release (branch `3.0`), its admin is XML forms and lists that a project cannot extend in PHP, and it has no price,
  stock or cart. The bridge would be a second repository with its own CI and releases, kept in step with this one.
- **One maintainer.** Every extra repository, release and version constraint is maintenance that competes with the
  product itself.
- **The slice architecture already does this.** `Commerce` is a vertical slice ([ADR 007](007-bounded-contexts-as-vertical-slices.md))
  that a site switches off (`commerce.enabled`, [ADR 009](009-forms-core-commerce-optional.md)), with optional
  dependencies (`mollie/mollie-api-php`, `dompdf/dompdf`) under `suggest` and `composer smoke-no-dev` proving the
  bundle boots without them. deptrac keeps the contexts apart.
- **The contracts a shop needs exist.** Form kinds, option sources and order line sources, availability per
  item and field roles were built for the bridge and work just as well for a slice in this package.
- **The name stops fitting.** `yiggle/form-wizard-bundle` and `Yiggle\FormWizardBundle\` would hold a PIM and a shop.
  The `@api` namespaces are frozen at 1.0 ([ADR 005](005-public-api-boundary.md)); a rename after that is a 2.0 break.
- **Hosting.** Sites run on shared hosting: MySQL 8 or MariaDB, no Elasticsearch, no long-running processes besides a
  cron-driven Messenger consumer.

## Decision

### 1. One repository, one Composer package, switchable slices

Two contexts join the existing eight: **`Catalog`** (the PIM) and **`Shop`** (selling catalogue items). Each is
switched on with its own key, off by default:

```yaml
yiggle_hive:
    commerce: { enabled: true }
    catalog: { enabled: true }
    shop: { enabled: true }   # requires catalog and commerce; the container build fails otherwise
```

A switched-off slice registers no routes, services, admin navigation, settings sections or setup checks. Its tables are
still created by the bundle's migrations ([ADR 012](012-bundle-owned-migrations.md)): migrations that depend on
configuration are error-prone, and an empty table costs nothing.

```mermaid
flowchart LR
    subgraph core[Core: Shared, Form, Submission, Upload, Mail, Webhook, Processing]
    end
    Commerce[Commerce: orders, tax, invoices, refunds, payments]
    Catalog[Catalog: products, variants, attributes, categories]
    Shop[Shop: prices, stock, cart, checkout]
    Commerce --> core
    Shop --> Catalog
    Shop --> Commerce
    Shop --> core
    Catalog --> Shared[Shared only]
```

### 2. Dependencies run one way

| Context | May use besides itself |
|---------|------------------------|
| `Catalog` | `Shared` |
| `Shop` | `Catalog`, `Commerce`, `Form`, `Submission`, `Shared` |
| `Commerce` | core contexts, as today; never `Catalog` or `Shop` |
| core contexts | as today; never `Commerce`, `Catalog` or `Shop` |

The catalogue never knows it is sold. A site uses `Catalog` alone as a product information system, and a forms-only
site (such as an event registration) uses neither.

### 3. The catalogue is an own PIM with dynamic, typed, translatable attributes

No product field is hard-coded besides identity. Everything else is an attribute an administrator defines.

The concepts are those of established PIMs (Akeneo), so people who know one recognise them and a later import maps
onto them. Code uses the class names; editors see plain words and never a code or storage kind:

| Akeneo | Class | Editor sees (EN / NL) |
|--------|-------|-----------------------|
| Family | `ProductType` | Product type / Producttype |
| Attribute | `Attribute` | Property / Eigenschap |
| Attribute group | `AttributeGroup` | Tab / Tabblad |
| Product model with variant axes | `Product` with `VariantAxis` | Product |
| Variant product | `Variant` | Variant |
| Attribute option | `AttributeOption` | Choice / Keuze |
| Category | `Category` | Category / Categorie |
| Completeness | `Completeness` | "Complete in Dutch: 8 of 10" |

| Concept | What it holds |
|---------|---------------|
| **Attribute** | Immutable `code`, a type key, translatable labels, an attribute group, *translatable* (value per locale or one for all), *required*, *unique*, type settings (scale, options, allowed reference targets, validation). |
| **Attribute group** | A tab in the product form, with translatable labels and a position. |
| **Product type** | The family: which attributes a product of this type has, their order, which are required per type, and which are **variant axes** (e.g. size, distance). |
| **Product** | `uuid`, product type, `sku`, enabled, created and changed. |
| **Variant** | `uuid`, its product, `sku`, its axis values. A variant inherits every product value it does not set itself. |
| **Attribute option** | Option `code` and translatable labels, for select attributes. |
| **Category** | A tree (materialized path) with translatable name and slug; products in categories with a position. |

**Values are stored in one typed table, one row per value** (owner product or variant, attribute, locale or null,
position). A row fills exactly one typed column, chosen by the attribute type's storage kind:

| Storage kind | Column | Used by |
|--------------|--------|---------|
| string | `VARCHAR(255)`, indexed | text, identifier |
| text | `TEXT` | long text, rich text (sanitized with `symfony/html-sanitizer` on save) |
| integer | `BIGINT` | integer; decimal as an integer with the attribute's scale (no floats, as with money) |
| boolean | `BOOLEAN` | yes/no |
| date | `DATE` / `DATETIME` | date, date and time |
| option | foreign key to attribute option | select; multi-select as several rows |
| reference | target type + id | product, variant, category, Sulu media, Sulu page; several rows for many |
| structured | `JSON` | the one escape hatch: data with its own shape (a size table, specifications), validated by its type, never filterable |

Relations between products (related, accessories, spare parts, bundle contents) are **reference attributes**, not a
separate association concept: one mechanism for every relation, typed, translatable labels, filterable and ordered.

**Attribute types are the extension point.** `AttributeTypeInterface` (`@api`) with `#[AsAttributeType('key')]`
declares the storage kind, the admin field, validation constraints, how a value is normalised for the website and the
search index, and whether it can be filtered or sorted on. The bundle ships the types in the table above.

**Completeness per locale:** a product is complete in a locale when all attributes its type marks as required have a
value there. The admin shows it; the website only lists complete, enabled products for its locale.

### 4. The admin is generated in PHP, never in XML

The product form is built per product type from attribute definitions: one tab per attribute group, one field per
attribute, through form metadata providers in PHP (the pattern of `FieldMetadataFactory` and
[ADR 016](016-settings-sections-in-php.md)). Lists get their columns and filters from attributes marked filterable. A
project extends both by registering attribute types or decorating `@api` providers. The admin follows the workspace
direction of [ADR 022](022-admin-workspaces-over-records.md) and the builder style of
[ADR 014](014-visual-form-builder.md): editors never see codes, storage kinds or JSON.

### 5. The website reads a resolved view, and searches through SEAL

- `ProductView` (`@api`, read-only) is a product or variant resolved for one locale, with fallback through the
  webspace's locale chain. Twig and the frontend contract ([ADR 020](020-frontend-contract.md)) read it; nothing on the
  website reads value rows directly.
- Products get URLs per locale through Sulu routes, a smart content data provider and a product selection content
  type, so pages show products without article hacks.
- Listing, filtering and search go through `cmsig/seal`, already a dependency. Its Loupe adapter (SQLite) works on
  shared hosting; larger sites switch adapters without code changes.

### 6. The shop sells catalogue variants and keeps what selling needs

The catalogue holds what a product *is*; the shop holds how it is *sold*:

- **Prices** per variant and currency as integer cents, and the **tax category** per variant. Prices never live in
  catalogue attributes. The shop adds its *Selling* tab to the product form through the catalogue's `@api` form
  section extension point, so the catalogue stays unaware of it.
- **Shipping** as methods with a cost per country zone and a tax category, added to the order as a line.
- **Stock** through an `AvailabilityInterface` implementation for `shop:` item references (ADR 019), so
  reservations, release on failed payments and refunds work as for forms.
- **A cart** in its own table, identified by a cookie token, priced server-side on every read, expiring after a
  configurable period. It feeds the order through an **order line source**.
- **Checkout is a form of the `checkout` kind.** Its required steps come from the kind; the shop owner orders the rest,
  adds fields and chooses B2B questions in the form builder. Field roles give country, company and VAT number
  their meaning, so tax, invoices and the order work unchanged.
- **Products as choices in any form** come from an **option source** over a category or product type, so a
  registration form can offer catalogue items as a dropdown without a cart.
- The cart is emptied when `OrderPaidEvent` arrives, never while pricing.

### 7. Everything is stable at 1.0; Catalog and Shop mature in 0.x releases

*Superseded by [ADR 038](038-release-based-contracts.md) (2026-12-11): 0.6 Forms, 0.7 Money for forms, 0.8 Catalog,
0.9 Shop, 0.10 CRM, 1.0.*

1.0 freezes the `@api` of every context, `Catalog` and `Shop` included; there is no experimental marker. They mature
in pre-releases that run in real projects, where a break is still allowed and listed in UPGRADE.md:

| Release | Contents |
|---------|----------|
| 0.6 | Everything since 0.5.0 (visual form builder, the commerce of ADR 019 so far) under the new name, after the Phase 10 security review |
| 0.7 | `Catalog` |
| 0.8 | `Shop` |
| 1.0 | All contexts stable; the BC check covers every `@api` type |

This lets the form builder go live in projects now, without freezing a catalogue or shop API that no project has
used yet.

### 8. The package is renamed to Yiggle Hive in 0.6

A hive is many cells forming one nest, as the switchable slices form one product. Renamed in one step, with a Rector
set and UPGRADE.md steps for existing sites:

| What | From | To |
|------|------|----|
| Composer package | `yiggle/form-wizard-bundle` | `yiggle/hive-bundle` |
| Root namespace | `Yiggle\FormWizardBundle\` | `Yiggle\Hive\` |
| Bundle class | `YiggleFormWizardBundle` | `YiggleHiveBundle` |
| Configuration root, translation domain, service tag prefix | `yiggle_form_wizard` | `yiggle_hive` |
| Twig namespace | `@YiggleFormWizard` | `@YiggleHive` |
| Tables | `fw_*` | `hive_*`, one migration; released migrations stay untouched (ADR 012) |
| Sulu security contexts, admin API paths, Stimulus identifiers | `fw` names | `hive` names, role grants migrated like the permissions per task |

Feature names stay where they describe a feature: the form *wizard*, `make:wizard-*` makers and the `/_wizard` website
routes belong to `Form` and keep their names. The bee is branding (logo, README, website); class names stay plain
(`Catalog`, `Shop`, `Commerce`, `Form`), never `Honeycomb` or `Cell`.

### 9. Not in v1

Each of these gets its own ADR when real demand shows its shape; none is built into v1 on speculation:

- **Import and export** (CSV, incoming webhooks, Messenger-driven syncs): designed as one model later, not a quick
  command.
- **Channels** (different values or assortments per webspace or sales channel).
- **Workflows and approval** of product changes; product versions beyond Sulu's activity log.
- **Asset management** beyond Sulu media references.
- **Rules** that fill or change values automatically, and **bulk editing**.
- **Price lists** per customer group or B2B, tiered prices.
- **Customer accounts**: v1 checks out as a guest; the order keeps the customer data.

## Consequences

### Positive

- One repository, one CI, one release, one `composer qa`. A contract change and its user ship in the same commit.
- Sites switch on what they use: forms only, forms and payments, a PIM, or a full shop.
- The PIM fits the bundle's own standards (deptrac, `@api`/`@internal`, migrations, PHP-built admin, server-side
  validation) instead of an external bundle's.
- Product data is relational and typed: filterable in SQL and in SEAL, with referential integrity for options and
  relations, and translatable per value.

### Negative

- The package grows. Hosts that only want forms download catalogue and shop code. This costs disk space only: switched
  off, none of it is registered.
- An own PIM is a large scope that stays this bundle's to maintain: attribute types, variants, completeness and search
  indexing; decision 9 keeps v1 from growing.
- EAV queries are harder to write than columns. They go through one query service per context and the literal-query
  PHPStan rule ([ADR 006](006-security-model.md)) applies unchanged: dynamic filters are parameters, never SQL text.
- The rename touches every file and every installed site once.

## Alternatives considered

- **`sulu/product-bundle` as the PIM (ADR 019):** unreleased, XML-only admin that projects cannot extend in PHP, and
  its release pace is outside our control. A catalogue is central enough to a shop to own.
- **Separate packages in separate repositories (bundle, shop bridge, PIM):** the cleanest boundary on paper, but three
  CIs, three releases and version constraints between them for one maintainer. deptrac gives the same boundary inside
  one package.
- **A monorepo split into several Composer packages:** smaller installs, but split tooling, per-package versions and
  cross-package BC checks. Worth revisiting only if forms-only installs become a real complaint.
- **Product values as one JSON document per product and locale:** simple to write, but filtering, sorting, uniqueness
  and referential integrity in MySQL or MariaDB JSON are weak or slow without a search engine. Kept only as the
  `structured` storage kind.
- **A table per product type with real columns (schema per type):** fastest queries, but every attribute change is a
  schema migration at runtime, which shared hosting and ADR 012 rule out.
- **Keep the article hacks:** no variants, no typed values, no integrity, and nothing an order can rely on.
- **Rename after 1.0:** a 2.0 break for every host; renaming before 1.0 is the cheapest moment there will be.

## Affected contexts

New: `Catalog`, `Shop`. Constrained: `Commerce` (must not use either), `Form` (checkout kind and option sources are
used by `Shop`), `Submission` (availability references for `shop:` items), `Shared`. The rename touches every context.

## Enforcement

- `deptrac.php` gets the `Catalog` and `Shop` contexts with the rules in decision 2; `composer deptrac` fails on a
  violation.
- A compiler pass fails the container build when `shop.enabled` is true without `catalog.enabled` and
  `commerce.enabled`.
- `PublicApiTest` and the BC check cover `Catalog` and `Shop` like every other context; there is no experimental
  marker to skip.
- `composer smoke-no-dev` boots the bundle with every slice switched off and with all switched on.
- `MySqlMigrationTest` covers the value table, the category tree and the table rename.
- The literal-query PHPStan rule covers the catalogue query services like every other repository.
