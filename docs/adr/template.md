# ADR NNN: Title in the imperative or as the chosen option

## Status

Proposed | Accepted (YYYY-MM-DD) | Superseded by [ADR NNN](NNN-title.md) | Deprecated (YYYY-MM-DD)

## Context

The problem and the forces at play: what the code or the users need, which constraints apply (Sulu, Symfony, hosting,
backward compatibility), and why this needs a decision now. Facts only; no solution yet.

## Decision

What we do, stated so a reviewer can check a change against it. Name the concrete classes, interfaces, tags,
attributes and configuration keys involved; every name must exist in the code.

```mermaid
flowchart LR
    A[Only when structure or flow matters] --> B[Delete otherwise]
```

## Consequences

What becomes easier and what becomes harder, including the cost for hosts and for contributors. Split into
*Positive* and *Negative* when both lists are non-trivial.

## Alternatives considered

Each serious alternative with the reason it was not chosen, so the question is not reopened without new arguments.

- **Alternative A:** why not.
- **Alternative B:** why not.

## Affected contexts

`Shared`, `Form`, `Submission`, `Upload`, `Mail`, `Webhook`, `Processing`, `Commerce`: list the ones whose code this
decision constrains, and the layers inside them where relevant.

## Enforcement

What fails when the decision is broken: the deptrac rule (`deptrac.php`), test (path) or PHPStan rule that keeps it
true. If only code review can check it, say so and why no tool can.
