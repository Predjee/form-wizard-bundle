# Form kinds

> **Who is this for:** developers who add a kind of form with its own rules, such as a shop's checkout.
> **What you will know:** what a form kind decides, how to register one and what the bundle enforces.

A form kind decides three things for every form of that kind:

- which field types the builder offers;
- which steps a new form starts with and always keeps;
- whether the forms get their own admin menu item and list.

The bundle registers one kind, `form`, which offers every field type, requires no steps and is listed under *Forms*.
Existing forms are of that kind. The *Forms* list shows kind `form` only, so forms of other kinds appear only under
their own menu item.

| `@api` type | Role |
|-------------|------|
| `Form\Application\Kind\FormKindInterface` | Implement it for your kind. |
| `Form\Application\Kind\AsFormKind` | Registers the class under a key: `#[AsFormKind('checkout')]`. |
| `Form\Application\Kind\RequiredStep` | A step every form of the kind keeps: a stable key and a first title. |
| `Form\Application\Kind\FormKindNavigation` | The admin menu item: label translation key, Sulu icon, position. |
| `Form\Domain\Model\WizardFormInterface::getKind()` | The key of a form's kind, for your own code. |

## Registering a kind

`bin/console make:wizard-form-kind Checkout` writes a skeleton. A complete kind:

```php
use Yiggle\FormWizardBundle\Form\Application\Kind\AsFormKind;
use Yiggle\FormWizardBundle\Form\Application\Kind\FormKindInterface;
use Yiggle\FormWizardBundle\Form\Application\Kind\FormKindNavigation;
use Yiggle\FormWizardBundle\Form\Application\Kind\RequiredStep;

#[AsFormKind('checkout')]
final class CheckoutFormKind implements FormKindInterface
{
    public function label(): string
    {
        return 'app.form_kind.checkout';
    }

    public function fieldTypes(): ?array
    {
        return ['text', 'email', 'tel', 'country', 'consent'];
    }

    public function requiredSteps(): array
    {
        return [new RequiredStep('customer', 'Your details')];
    }

    public function navigation(): ?FormKindNavigation
    {
        return new FormKindNavigation('app.form_kind.checkout', 'su-shopping-cart', 36);
    }
}
```

The class is autoconfigured. Two kinds with the same key fail the container build. Put the label translations in the
`admin` domain, in every admin language you support.

## What the bundle enforces

- **Field types.** The builder palette offers only the kind's field types (`null` offers all of them). Saving a form
  with another type, also within a repeating group, is refused with a message that points to the field.
- **Required steps.** A new form of the kind starts with these steps, in this order. The editor may rename them, move
  them and add fields to them, but saving the form without one is refused. The bundle marks the step with the
  `RequiredStep` key, so never change a key once forms of the kind exist.
- **Admin list.** With a navigation item, the kind gets its own list and *Add* screen; a form added there gets the
  kind. Editing uses the same tabs as every form. The list is behind the *Forms* permission.
- **Fixed kind.** A form keeps the kind it was created with.

When the package that registered a kind is removed, its forms keep working with the fields they have, but they no
longer appear in any admin list. Reinstall the package to edit them again.

## Rules for your implementation

- Keys are stored in the database: the kind key in `fw_forms.kind` and the required step key in `fw_steps.kind_step`.
  Use lowercase letters, digits and `_`, and do not rename them.
- Keep the methods free of side effects and cheap: the admin calls them on every request that builds the menu or the
  builder.
- Run the bundle's migrations after updating; `Version20261213120000` adds both columns.
