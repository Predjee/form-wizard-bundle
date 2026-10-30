# FW-403 – BTW en valuta

**Acceptatiecriteria:**
- Per prijsveld een BTW-tarief uit een vaste lijst (21%, 9%, 0%, vrijgesteld) en of prijzen inclusief of exclusief BTW zijn ingevoerd.
- Bon en mail tonen subtotaal, BTW per tarief en totaal.
- Valuta per formulier in te stellen (standaard EUR) in plaats van hardcoded `'EUR'` in `WizardContentController` en `WizardController`.
- Bedragen intern altijd in centen; afronding per regel volgens één gedocumenteerde regel.
- CSV-export bevat bedragen excl. BTW, BTW en incl. BTW.

**Afhankelijk van:** FW-203.
