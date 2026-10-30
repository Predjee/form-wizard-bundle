# FW-004 – CSV/formula-injectie in export voorkomen

**Waarom:** ingevulde waarden als `=HYPERLINK(...)` worden uitgevoerd zodra een beheerder de export in Excel opent.

**Acceptatiecriteria:**
- Cellen die beginnen met `=`, `+`, `-`, `@`, tab of carriage return krijgen een `'` ervoor.
- Geldt voor waarden én kolomkoppen.
- Bedragen en datums die de bundle zelf genereert blijven ongewijzigd.
- Unit test in `SubmissionCsvExporterTest`.

**Technische hints:** een kleine `CsvCellSanitizer` in `Application/Export`, aangeroepen in `WizardSubmissionExportController` vlak voor `fputcsv`.

**Afhankelijk van:** niets.
