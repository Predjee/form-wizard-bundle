# FW-301 – Bestand uploaden

**Acceptatiecriteria:**
- Beheerder kiest toegestane soorten uit een vaste lijst (*Afbeeldingen*, *PDF*, *Word/Excel*), maximale grootte in MB en maximaal aantal bestanden. Geen MIME-types in de UI.
- Server valideert type op inhoud (niet op extensie) en grootte; standaard maximaal 10 MB.
- Bestanden worden opgeslagen buiten de webroot (Flysystem-adapter, configureerbaar), met willekeurige bestandsnamen.
- Uploads blijven bewaard tussen stappen (tijdelijk, met opruimtaak voor verlaten sessies na 24 uur).
- In de admin-mail als bijlage óf als beveiligde downloadlink (instelbaar); in de klantmail standaard niet.
- Download vanuit de admin alleen met de permissie uit FW-002.
- In de CSV een bestandsnaam plus admin-downloadlink.

**Afhankelijk van:** FW-002.
