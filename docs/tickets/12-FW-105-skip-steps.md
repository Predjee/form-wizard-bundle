# FW-105 – Stappen overslaan

**Acceptatiecriteria:**
- Een stap met een niet-kloppende voorwaarde wordt overgeslagen bij *Volgende* en *Vorige*.
- De voortgangsbalk toont alleen relevante stappen.
- Antwoorden in een overgeslagen stap worden bij afronden verwijderd (via FW-102).

**Technische hints:** onderzoek eerst het skip-mechanisme van Symfony Form Flow; anders zelf in `WizardFlowType` / navigator.

**Afhankelijk van:** FW-101, FW-102.
