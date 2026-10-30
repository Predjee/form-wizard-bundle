# FW-201 – Gegevens invoegen in onderwerp en tekst

**Waarom:** "Beste {voornaam}, bedankt voor je aanvraag {referentie}" is de basis van elke bevestigingsmail.

**Acceptatiecriteria:**
- Onderwerp en mailteksten ondersteunen variabelen: elk formulierveld, plus `referentie`, `datum`, `totaal`, `betaalstatus`, `formuliernaam`.
- In de admin een knop **Gegevens invoegen** naast het onderwerp en in de teksteditor; de lijst toont velden op label, gegroepeerd per stap. De beheerder typt nooit zelf tokens.
- Intern opgeslagen als token (bijvoorbeeld `{{field:step-uuid:naam}}`), in de editor zichtbaar als een label-chip (*[Voornaam]*).
- Ingevulde waarden worden altijd HTML-geëscaped vóór invoegen; geen Twig-evaluatie van beheerderstekst.
- Leeg veld → lege string, optioneel met een standaardwaarde (*[Voornaam], anders "klant"*).
- Onzichtbare velden (Epic 1) zijn leeg.

**Technische hints:** een `MailTemplateRenderer` in `Application`, met simpele token-vervanging; hergebruik `FieldValueMapper` voor leesbare waarden.

**Afhankelijk van:** FW-007 (sanitizer).
