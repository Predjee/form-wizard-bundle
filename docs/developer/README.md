# Developer guide

> **Who is this for:** developers who extend Yiggle Hive from their own project, or contribute to the bundle itself.
> **What you will know:** where to start for either.

## Extending Yiggle Hive

Start with [Getting started](getting-started.md): one extension built, named, tried and tested in fifteen minutes.

| Page | Covers |
|------|--------|
| [Getting started](getting-started.md) | Your first extension, end to end, and where to go next |
| [Extending](extending/README.md) | Every extension point, one page each with a runnable example |
| [Reference](reference.md) | Events, messages, services, tags, Twig functions, console commands, translation domains, routes |
| [Testing your extension](testing.md) | Unit tests for field types, listeners and payment providers, and checking the wiring |

Build only on types marked `@api`. The forms are stable. Prices, payments, discount codes, VAT and orders are a
preview until 0.7: their `@api` types are also `@experimental` and may change in any release; their extension points
are listed apart in [Extending](extending/README.md#preview-money-for-forms). Installing and configuring is in the
[user guide](../user/README.md).

## Contributing to the bundle

| Page | Covers |
|------|--------|
| [Contributing](../../CONTRIBUTING.md) | Setup, how a change is shaped, versioning, commits and how the bundle tests itself |
| [Architecture](architecture.md) | Concepts, context map, request and message flows, payment lifecycle, data model |
| [Builder parity](builder-parity.md) | What the visual form builder covers, each with its round-trip test |
| [Architecture decisions](../adr/README.md) | Why things are built this way |
