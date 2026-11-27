# Documentation

> **Who is this for:** anyone looking for the right page.
> **What you will know:** where each kind of documentation lives and which folder answers your question.

The [README](../README.md) is the entry point: what the bundle does, compatibility and a quick start. Everything else
lives here, split by audience.

| Folder | Audience | Answers |
|--------|----------|---------|
| [`user/`](user/README.md) | Site builders and editors who install and use the bundle | How do I install, configure, build forms, handle submissions and keep it running? |
| [`developer/`](developer/README.md) | Developers who extend the bundle or contribute to it | How is it built, how do I extend it, what is the API? |
| [`adr/`](adr/README.md) | Contributors and integrators | Why is it built this way, and what keeps it that way? |
| [`recipe/`](recipe/README.md) | Maintainers | The Symfony Flex recipe submitted to `symfony/recipes-contrib`. |

Release notes and upgrade steps sit next to the README: [CHANGELOG](../CHANGELOG.md) and [UPGRADE](../UPGRADE.md).
How pages are written (tone, page header, code examples, diagrams) is in [CONVENTIONS](CONVENTIONS.md).

## Pages being moved

These pages predate the split and are being folded into `user/` and `developer/`. Until then they
are still the reference:

- [`extension-points.md`](extension-points.md) → `developer/extending/`
- [`mental-model.md`](mental-model.md) → `developer/architecture.md`
- [`payment-lifecycle.md`](payment-lifecycle.md) → `developer/` (the editor view is in [`user/building-forms.md`](user/building-forms.md#payments))
