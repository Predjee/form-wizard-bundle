# ADR 001: One language per form, without draft/live stages

## Status

Accepted (2026-11-25)

## Context

Sulu content is multilingual by design: a page has dimension content per locale and a draft and a live stage. A
wizard form does not. Everything an editor enters is stored once:

- `hive_forms`: `title`, `closed_message`, `submit_label`, the success and payment screens (`success_title`,
  `success_text`, `payment_pending_*`, `payment_failed_*`), mail subjects and texts (`subject`, `customer_subject`,
  `mail_text_admin`, `mail_text_customer`) and the JSON columns `customer_text_blocks` and `status_mails`;
- `hive_steps`: `title`, `step_instruction`;
- `hive_fields`: `label` and the JSON `config` (options, help texts, placeholders);
- `hive_step_fields`: the JSON `overrides`.

The texts the bundle ships (buttons, validation messages, receipt headings, defaults for empty settings) come from
the `yiggle_form_wizard` translation domain (English and Dutch) and follow the current translator locale. In a web
request that is the request locale. In a Messenger worker it is the application's default locale, so
`SubmissionMailComposer` renders the shipped mail texts of a German form in English (or Dutch) when the mail is
sent asynchronously. The form itself does not know its language.

0.5.0 is the release in which the schema is settled (one baseline migration and one upgrade migration from 0.4.2).
The admin write messages (FW-820) and the Sulu Trash payload (FW-821) serialise the form aggregate. Whatever model
we choose now becomes their payload, so the decision cannot wait until after 0.5.0.

The bundle's users build registration and order forms for one event, club or shop. A form collects submissions,
and its export, processing dashboard, mails and payment settings all belong to that form. The sites known to use the
bundle are single-language.

## Decision

A form has exactly one language. Multilingual sites create one form per language and select the matching form on
the page of each locale through the `single_wizard_selection` (or `wizard_selection`) content type. The bundle does not translate editor-entered
text and has no draft/live stages for forms.

The form records its language, so that work outside the request renders in the form's language:

- `hive_forms.locale` (nullable string, `WizardFormInterface::getLocale(): ?string`). `null` means "the application's
  default locale", which is also what every form upgraded from 0.4.2 gets.
- The Sulu admin shows it as a select of the webspace locales on the form's *Details* tab.
- Code that renders texts for a form outside the frontend request (mails, receipts, PDFs, webhook labels, the test
  mail) switches the translator to the form's locale through Symfony's `LocaleSwitcher::runWithLocale()`. It does not
  read `TranslatorInterface::getLocale()` or the request.
- The frontend request keeps using the request locale. On a correctly configured site both are the same, and the
  request wins when they differ, so a misconfigured form never shows a mix of languages within one page.
- The admin keeps using the admin user's locale for its own UI. Labels shown there that come from the form (column
  headers, field labels in the export) are the form's text as entered.

```mermaid
flowchart LR
    subgraph Page["Sulu page per locale"]
        NL["/nl/inschrijven"] --> FNL["Form 'Inschrijving' (locale nl)"]
        DE["/de/anmeldung"] --> FDE["Form 'Anmeldung' (locale de)"]
    end
    FNL --> SNL["Submissions, export, mails (nl)"]
    FDE --> SDE["Submissions, export, mails (de)"]
```

## Consequences

*Positive*

- The schema stays as it is, plus one nullable column. The upgrade migration from 0.4.2 adds `locale` and touches
  no existing data.
- The FW-820 message payloads and the FW-821 Trash payload carry one value per text, not a map per locale.
- Submissions, exports and the processing dashboard stay per form, which is how organisers already work: the Dutch
  and German registrations are separate lists with their own mail settings and receivers.
- Mails, receipts and PDFs sent from a worker use the form's language instead of the default locale.
- Each language can differ in more than wording: other steps, fields, prices or receivers per market cost nothing.

*Negative*

- A structural change (a new field, a different price) must be made in every language copy. The editor duplicates the
  form and translates it; the bundle does not keep copies in sync.
- Reporting across languages means exporting each form and combining the files.
- Editors cannot prepare changes to a live form; they save directly. A larger change is made on a copy that replaces
  the old form on the page when it is ready.

## Alternatives considered

- **Translatable texts per Sulu locale (one form, texts per locale).** Every text column listed under *Context* moves
  to a translation table or a per-locale JSON map, including the keys inside `config`, `overrides`,
  `customer_text_blocks` and `status_mails`. The admin needs Sulu's locale switcher with fallback rules for missing
  translations, a submission must record its locale, the export needs a header language, and the upgrade migration
  must move all existing text into the default locale. FW-820 and FW-821 payloads become maps per locale. That is the
  largest change in the release, for a need no current user has. If it is ever needed, the columns of this ADR remain
  the default-locale text and a translation overlay can be added without changing them, so choosing one language now
  does not force a second schema break later.
- **Draft/live stages.** Sulu implements them with a second copy of the dimension content and a publish step.
  For forms that means a second copy of the whole aggregate (form, steps, fields, step fields) and a rule for what
  happens to submissions made against a version that is no longer live. The benefit (preparing a change) is covered
  by editing a copy. Not worth the cost.
- **No locale on the form; use the request locale for everything.** Breaks as soon as anything runs outside the
  request, which in 0.5.0 includes all mails when Messenger is asynchronous.

## Affected contexts

- `Form`: `WizardFormInterface::getLocale()`, the `hive_forms.locale` column, the admin form metadata.
- `Mail`: composition and branding switch to the form's locale; the test mail and confirmation resend do the same.
- `Submission`, `Commerce`, `Webhook`: receipts, PDFs and webhook payload labels rendered outside the request use the
  form's locale.

## Enforcement

- A functional test sends a confirmation mail for a form with locale `nl` from a context whose default locale is
  `en`, and asserts the shipped texts are Dutch.
- Code review for new renderers: a static rule cannot tell whether a call to `TranslatorInterface::getLocale()` runs
  inside or outside a request, so reviewers reject that call in `Mail`, `Submission`, `Commerce` and `Webhook`
  application code.
