# Stimulus controllers

> **Who is this for:** developers who add browser behaviour to the wizard or replace one of the bundle's controllers.
> **What you will know:** which controllers the bundle ships, how to add your own to the wizard form, and how to switch one off or replace it.

The bundle ships its controllers as a Symfony UX package (`@yiggle/hive-bundle`) for AssetMapper, with no
build step ([ADR 013](../../adr/013-frontend-assets-per-context.md)). `bin/console yiggle:hive:install` adds them to your
`assets/controllers.json`.

| Controller | Identifier | Loaded | Does |
|------------|------------|--------|------|
| `condition` | `yiggle--hive-bundle--condition` | eager | Shows and hides fields, steps and options as answers change. |
| `field-validation` | `yiggle--hive-bundle--field-validation` | eager | Validates a field while the visitor types and when it loses focus, and shows the errors in `.yw-errors`. |
| `receipt-trigger` | `yiggle--hive-bundle--receipt-trigger` | eager | Refreshes the receipt when a priced answer changes. Commerce only. |
| `repeatable` | `yw-repeatable` | eager | Adds and removes rows of a repeatable group. |
| `step-focus` | `yiggle--hive-bundle--step-focus` | eager | After a step change moves focus to the step heading, or to the error summary after a failed validation, and announces "Step x of y: title". |
| `captcha` | `yiggle--hive-bundle--captcha` | lazy | Loads and renders the Turnstile widget. |

`hive_form_attributes()` puts the first three on the wizard's `<form>`; the others sit on their own elements.

Before 0.6 the package was `@yiggle/form-wizard-bundle` and the identifiers started with `yiggle--form-wizard-bundle--`.
They are deprecated and no longer registered: rename the key in `assets/controllers.json` and the identifiers in your
own markup ([UPGRADE.md](../../../UPGRADE.md#05-to-06-yiggle-hive)).

## Add your own controller

Pass your controller to `hive_form_attributes()` in an overridden layout; it is appended to the bundle's:

```twig
{# templates/bundles/YiggleHiveBundle/submission/wizard/variants/card.html.twig #}
{{ form_start(form, { attr: hive_form_attributes(wizardId, { 'data-controller': 'wizard-analytics' }) }) }}
```

```js
// assets/controllers/wizard_analytics_controller.js
import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    connect() {
        this.element.addEventListener('submit', () => {
            window.dataLayer?.push({ event: 'wizard_step', form: this.element.id });
        });
    }
}
```

The wizard renders inside a Turbo frame and replaces the form on every step. Do your work in `connect()` and clean
up in `disconnect()`; never rely on `DOMContentLoaded`.

## Switch off or replace a bundle controller

Set `enabled` to `false` in your `assets/controllers.json`:

```json
{
    "controllers": {
        "@yiggle/hive-bundle": {
            "field-validation": {
                "enabled": false,
                "fetch": "eager"
            }
        }
    }
}
```

To replace it, register your own controller under the same identifier in `assets/bootstrap.js`:

```js
// assets/bootstrap.js
import { startStimulusApp } from '@symfony/stimulus-bundle';
import FieldValidation from './form_wizard/field_validation_controller.js';

const app = startStimulusApp();
app.register('yiggle--hive-bundle--field-validation', FieldValidation);
```

Keep the markup contract in [Templates and styling](templates.md#javascript-contract-keep-these-when-you-override):
the server-side rules and conditions stay in force whatever the browser does, so a replaced controller changes
only what the visitor sees before posting.
