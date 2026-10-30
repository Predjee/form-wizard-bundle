# FW-304 – Aantal × prijs

**Waarom:** "3 tickets à € 15" of "2 extra lunches".

**Acceptatiecriteria:**
- Veldtype *Aantal met prijs*: stukprijs, minimum, maximum, stapgrootte, standaard aantal.
- Bon toont "3 × Ticket à € 15,00 = € 45,00".
- Server valideert min/max; prijs = aantal × stukprijs in centen, zonder floats.
- Ook bruikbaar in herhaalgroepen.
- Optioneel: een veld uit een eerdere stap als aantal gebruiken (bijvoorbeeld aantal rijen in een herhaalgroep).

**Afhankelijk van:** niets.
