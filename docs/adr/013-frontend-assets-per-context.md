# ADR 013: Ship website assets for AssetMapper without a build and admin assets as a Sulu admin package

## Status

Accepted (2026-11-27). How the code in these places must behave is [ADR 020](020-frontend-contract.md).

## Context

The bundle has two frontends with different toolchains. The website wizard runs in the host's theme; hosts use
AssetMapper and Stimulus and deploy to hosting without Node.js. The Sulu admin is a React application that Sulu
builds with its own webpack setup (`sulu:admin:update-build`) from the host's `assets/admin/package.json`.

A single build for both would force Node.js into website deployments or force the admin code into AssetMapper,
which cannot compile it. Up to 0.4 hosts mapped controller paths and webpack aliases by hand.

## Decision

1. **Website: plain ES modules, no build.** `assets/controllers/` holds Stimulus controllers grouped by context
   (`submission/`, `commerce/`) and `assets/styles/form_wizard.css` the optional stylesheet. When AssetMapper is
   installed, `config/prepend/shared.php` maps both paths, and `assets/package.json` declares the controllers as
   a Symfony UX package, so a host only enables them in `assets/controllers.json`. No npm, importmap entry or
   `app.register()` is needed; production serves them with `asset-map:compile`.

2. **Admin: a Sulu admin package.** `assets/admin/` is a package (`assets/admin/package.json`, entry
   `index.js`) with one folder per context (`form/`, `mail/`, `submission/`, `processing/`, `shared/`). The host
   adds it as a `file:` dependency in its `assets/admin/package.json`, imports it in `assets/admin/app.js`, runs
   `sulu:admin:update-build` and commits `public/build/admin`. The code is plain JavaScript without JSX, since
   Sulu's webpack transpiles only `sulu-*-bundle` packages.

3. **The two never import each other.** Hosts exclude `*/assets/admin/*` from AssetMapper. Code both need is
   copied, not imported; the only copy today is `condition_rules.js`
   ([ADR 011](011-one-condition-evaluator.md)), kept identical by a test.

4. **What the host builds.** Nothing for the website. For the admin: `sulu:admin:update-build` after installing
   or upgrading the bundle, on a development machine, with the output committed, so production needs no Node.js.

```mermaid
flowchart LR
    subgraph Bundle
        Controllers[assets/controllers]
        Styles[assets/styles]
        Admin[assets/admin]
    end
    Controllers -->|AssetMapper path + controllers.json| Website[website, no build]
    Styles -->|AssetMapper path| Website
    Admin -->|file: dependency + sulu:admin:update-build| Build[public/build/admin, committed]
```

## Consequences

*Positive.* Website installs and deploys need no Node.js; enabling the controllers is one JSON entry. The admin
follows Sulu's own extension path, so it upgrades with Sulu.

*Negative.* Every admin change requires hosts to rebuild and commit the admin, and to refresh the `file:` copy in
`node_modules`; the upgrade notes must say so. Code shared between website and admin is duplicated. Without JSX,
admin components are more verbose.

## Alternatives considered

- **Ship prebuilt website bundles.** Rejected: hosts could not override or tree-shake them, and AssetMapper
  already serves ES modules.
- **Build the website assets with the admin webpack.** Rejected: brings Node.js into website deployments, against
  the hosting constraint.
- **Ship a prebuilt admin.** Rejected: Sulu builds one admin bundle from all packages; a separate prebuilt one
  cannot share Sulu's React and MobX instances.

## Affected contexts

`Submission` and `Commerce` (website controllers), `Form`, `Mail`, `Submission`, `Processing`, `Shared` (admin
package); `config/prepend/shared.php`.

## Enforcement

- `tests/js/condition_rules_copy.test.mjs`: the admin copy equals the website port.
- That website code stays build-free (no bare imports beyond `@hotwired/stimulus` and `@hotwired/turbo`, no JSX or TypeScript) and
  admin code stays out of `assets/controllers` is checked in code review; no test runs a host's AssetMapper or
  Sulu admin build.
