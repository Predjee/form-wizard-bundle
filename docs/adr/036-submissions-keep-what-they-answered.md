# ADR 036: Let a submission keep the definition it was answered against

## Status

Accepted (2026-12-10). Carries out point 7 (second half) of [ADR 030](030-target-architecture-before-1-0.md) as its
step 7.

## Context

A submission stored its answers as JSON keyed by step uuid and field name, and every reader looked the questions up
in the live form. After an editor renamed a field, changed its options or removed a step, mails sent again, the
webhook payload and the submission detail showed old answers under new questions, or lost them. Prices were already
kept as order lines (ADR 025); the questions were not.

## Decision

1. **A versioned snapshot.** `Form\Domain\Definition\FormDefinition` is a final readonly value object of a form's
   steps and fields as visitors answered them: per step its uuid, title, position, instruction and conditions, per
   field its step field uuid, name, label, type, configuration, required flag, width, conditions and mail flags.
   `FormDefinition::of($form)` takes it; `toArray()` writes format version 1 and `fromArray()` reads it. Its `hash()`
   identifies the content.
2. **Stored once per content.** `FormDefinitionRecord` (table `hive_form_definitions`, keyed by hash) holds the JSON,
   the form uuid and whether it was reconstructed. A submission refers to its record (`definition_hash`), so a form
   that does not change costs one row however many submissions it gets. `SubmissionCreator` records the definition
   when a submission is placed.
3. **Readers ask the submission.** `SubmissionInterface::getDefinition()` returns the snapshot, and
   `FormDefinition::asForm()` gives a read-only, unmanaged form graph, so mails, the webhook payload and the
   submission detail read the questions the person answered without changing their signatures.
4. **Typed answers.** `Submission\Domain\Answer\Answers::of($definition, $data)` pairs each field of the snapshot with
   its stored value as an `Answer`; the stored JSON keeps its format.
5. **Existing submissions.** The release's migration builds a definition from each form as it is at migration time,
   marks it `reconstructed`, and links every existing submission of that form to it.

## Consequences

*Positive.* What a person answered stays readable under the questions they saw, also after the form changes.

*Negative.* A reconstructed definition shows today's questions for submissions placed before 0.6;
`SubmissionInterface::isDefinitionReconstructed()` tells them apart, and the submission detail says so in a notice. The export has one set of columns for
all its submissions: the questions of the live form and of the definitions the exported submissions were answered
against, joined by step field uuid, labelled and ordered by the newest definition, with questions only older
definitions have at the end. Each row is read through its own snapshot.

## Alternatives considered

- **A snapshot per submission.** Simple, but a busy form would store its definition thousands of times.
- **Versioning the form entities.** Every edit would copy steps and fields; the editor and its rules would have to
  know about versions.
- **Converting the stored answers to typed JSON now.** The format change would touch every stored submission for no
  reader that needs it yet.

## Affected contexts

`Form` (the snapshot), `Submission` (the record, the link, answers), `Notification` (mails and webhooks read the
snapshot).

## Enforcement

- `tests/Unit/Form/Domain/Definition/FormDefinitionTest.php`: the snapshot round-trips and its hash follows content.
- `tests/Unit/Submission/Application/Admin/SubmissionDetailBuilderTest.php`: a relabelled field keeps its old label in
  the detail of an earlier submission.
- `MySqlMigrationTest`: the migration links every existing submission to a reconstructed definition.
