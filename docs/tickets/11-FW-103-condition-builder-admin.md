# FW-103 – Regelbouwer in de Sulu-admin (leek-vriendelijk)

**Waarom:** beheerders moeten voorwaarden instellen zonder technische kennis. Volg de admin-UX-regels in `AGENTS.md`.

**Wat:** per veld een tab of sectie *Wanneer tonen?*.

**Acceptatiecriteria:**
- Standaard: keuzerondje **Altijd tonen** / **Alleen tonen als…**.
- Bij *Alleen tonen als…* een regel als zin: [veld ▾] [is ▾] [waarde ▾]. Knop *+ Nog een voorwaarde*. Bij twee of meer regels verschijnt: *Toon als* [alle ▾ / een van ▾] *voorwaarden klopt*.
- Veld-dropdown: alleen eerdere velden, op label, gegroepeerd per stap.
- Operator-dropdown: alleen operators die het bronveld ondersteunt, met de leesbare labels.
- Waarde: bij keuzevelden een dropdown met de opties van het bronveld (multi-select bij *is een van*); bij vinkjes geen waardeveld; bij getallen een getalveld; anders tekst.
- In de veldenlijst een badge met de regel in leesbare taal.
- Waarschuwing bij verwijzing naar een verwijderd veld of optie, en bij een verplicht veld dat nooit zichtbaar kan worden.
- Zelfde UI op stap-niveau: *Wanneer deze stap tonen?*.

**Technische hints:** een custom Sulu field type (React, in `assets/admin`) is waarschijnlijk nodig omdat de opties afhangen van andere velden. Lever een admin-endpoint dat per formulier de beschikbare velden, operators en opties teruggeeft (met permissiecheck uit FW-002).

**Afhankelijk van:** FW-101, FW-002.
