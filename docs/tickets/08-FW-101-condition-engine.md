# FW-101 – Regel-engine (domein)

**Waarom:** formulier, prijs, mail en export moeten exact dezelfde beslissing nemen over wat zichtbaar is. Dat kan alleen met één centrale engine.

**Wat:** value objects en een evaluator, zonder UI.

**Acceptatiecriteria:**
- `Domain/Model/Condition/ConditionSet` (match: `all` | `any`, lijst `ConditionRule`) en `ConditionRule` (`field`, `operator`, `value`).
- Enum `ConditionOperator`: `Is`, `IsNot`, `IsOneOf`, `IsNoneOf`, `IsFilled`, `IsEmpty`, `IsChecked`, `IsNotChecked`, `GreaterThan`, `LessThan`.
- `ConditionEvaluatorInterface::isSatisfied(ConditionSet, array $answers): bool` en `visibleFields(WizardFormInterface, array $submittedData): VisibilityMap`.
- Een veld waarvan het bronveld zelf onzichtbaar is, is ook onzichtbaar (keten).
- Veldtypes geven aan welke operators zinvol zijn: nieuwe methode `getSupportedConditionOperators()` op de handler, met een standaard in `AbstractWizardFieldTypeHandler`.
- Multi-select: `Is` betekent "bevat".
- Opslag: JSON-kolom `conditions` op `WizardStepField` en `WizardStep` (nullable).
- Unit tests voor elke operator, `all`/`any`, ketens en ontbrekende bronvelden (→ onzichtbaar, geen exceptie).

**Technische hints:** verwijs naar velden op veldnaam plus step-uuid, zodat hernoemen van labels niets breekt. Lever een `VisibilityMap` met `isVisible(stepUuid, fieldName)`.

**Afhankelijk van:** niets.
