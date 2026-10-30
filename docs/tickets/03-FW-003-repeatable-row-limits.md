# FW-003 – Minimum en maximum aantal rijen server-side afdwingen

**Waarom:** `minRows`/`maxRows` van de herhaalgroep worden alleen in JavaScript gecontroleerd. Een bezoeker kan duizenden rijen posten of het maximum aantal tickets of deelnemers omzeilen.

**Acceptatiecriteria:**
- Meer dan `maxRows` of minder dan `minRows` geeft een validatiefout met een vertaalde melding.
- Zonder ingestelde `maxRows` geldt een harde bovengrens uit de bundle-config (standaard 50).
- Unit test op de constraints, functionele test met een gemanipuleerde POST.

**Technische hints:** `RepeatableGroupFieldTypeHandler::getConstraints()` retourneert `new Assert\Count(min:, max:)`. Config: `yiggle_form_wizard.limits.max_repeatable_rows`.

**Afhankelijk van:** niets.
