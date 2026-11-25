# Documentation conventions

> **Who is this for:** anyone writing or reviewing documentation in this repository.
> **What you will know:** where a page belongs, how it starts, how code examples and diagrams are written.

## Audience per folder

| Location | Reader | Assumes | Never contains |
|----------|--------|---------|----------------|
| `README.md` | Someone deciding whether to use the bundle | Symfony and Sulu basics | Reference material; link to the guides instead |
| `docs/user/` | Site builders and editors | Can run Composer and console commands, edits YAML | Class names beyond configuration keys, internals |
| `docs/developer/` | Developers extending or contributing | Symfony DI, Doctrine, Messenger, Sulu admin | Click-paths in the admin (link to `user/`) |
| `docs/adr/` | Contributors and integrators | Has read `developer/architecture.md` | How-to steps; an ADR explains a decision |
| `CHANGELOG.md`, `UPGRADE.md` | Anyone upgrading | Knows their current version | Ticket numbers, internal history |

A page answers one question for one reader. When a page starts serving two audiences, split it and link both ways.

## Every page starts the same way

```markdown
# Title

> **Who is this for:** the reader, in one line.
> **What you will know:** the outcome, in one line.
```

Then the shortest path to the outcome. Background goes after the steps, not before.

## Tone

- English, second person ("you"), present tense, active voice.
- Short sentences. One idea per paragraph.
- Say what to do, then why. Do not explain what the reader did not ask.
- Name things exactly as they appear in the code, the admin or the configuration (`fw_submissions`,
  `yiggle_form_wizard.mail.from`, *Submissions* tab).
- No ticket numbers in user-facing pages; they belong in `docs/tickets/` and commit messages.

## Code examples

- Examples use `@api` types only. A developer copying an example must not depend on an `@internal` class; if an
  example needs one, the type should become `@api` or the example is wrong.
- Examples run as written: complete `use` statements, real class and service names, configuration that passes
  `bin/console lint:yaml` and `lint:container`.
- PHP examples follow the bundle's code standard (strict types, `final` where the bundle uses it, constructor promotion).
- Show the file path above each block when the location matters (`config/packages/yiggle_form_wizard.yaml`).
- Shell commands assume the host project root and are prefixed with nothing (no `$`).

## Diagrams

Diagrams are Mermaid in fenced ```` ```mermaid ```` blocks, so they render on GitHub without plugins and stay
diffable. Pick the type by what the diagram shows:

| Shows | Mermaid type |
|-------|--------------|
| A flow with decisions (wizard steps, condition evaluation) | `flowchart TD` or `flowchart LR` |
| A request or message path across components | `sequenceDiagram` |
| A lifecycle (submission, payment) | `stateDiagram-v2` |
| The context map | C4-style `flowchart` with one `subgraph` per context |
| Database tables | `erDiagram` |

Rules:

- Use only syntax GitHub renders: no `%%{init}%%` themes, no click handlers, no icons, no HTML labels.
- Label nodes with names from the code (class, message, event, state) so readers can search for them.
- One diagram, one point. More than about 15 nodes means the diagram should be split.
- A diagram supports the text; the text must still make sense without it.

## Links

- Relative links between pages in `docs/`; absolute GitHub links from the README so they work on Packagist.
- Link to an ADR instead of repeating its reasoning.
