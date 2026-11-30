# Developer guide

> **Who is this for:** developers who extend the bundle or contribute to it.
> **What you will know:** which page answers your question: how the bundle is built, how to extend it, and what its API is.

| Page | Covers |
|------|--------|
| [Architecture](architecture.md) | Concepts, context map, request and message flows, payment lifecycle, data model |
| [Extending](extending/README.md) | One page per extension point, each with a runnable example |
| [Reference](reference.md) | Events, messages, services, tags, Twig functions, console commands, translation domains, routes |
| [Testing your extension](testing.md) | Testing extensions, and how the bundle's own tests are set up |
| [Builder parity](builder-parity.md) | What the visual form builder must cover before it becomes the default editor |

Start with [Extending](extending/README.md) to add behaviour, or [Architecture](architecture.md) to change the
bundle itself. Installing and configuring is in the [user guide](../user/README.md); why things are built this way
is in the [ADRs](../adr/README.md).
