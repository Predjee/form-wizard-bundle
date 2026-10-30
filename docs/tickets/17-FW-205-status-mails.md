# FW-205 – Mails per betaalstatus

**Acceptatiecriteria:**
- Instelbare mails voor: *Betaling gelukt* (de huidige bevestiging), *Betaling mislukt/geannuleerd* (met link om opnieuw te betalen), *Betaling nog open na X uur* (herinnering, optioneel).
- Elk met eigen onderwerp en tekst, standaard uit behalve *gelukt*.
- Verstuurd via Messenger, nooit dubbel (idempotent per inzending en type).

**Afhankelijk van:** FW-005, FW-201.
