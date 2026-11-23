# FW-505 – Verwerkingsdashboard voor technisch beheer

**Waarom:** de formulierrapportage (FW-504) gaf klantcijfers, maar wie de site beheert wil weten of de achtergrondverwerking loopt: blijft er iets in de wachtrij hangen, draait de consumer, welke berichten zijn mislukt en waarom. Daarnaast lichtten in het menu "Formulieren" en "Formulierrapportage" allebei op, omdat Sulu een menu-item actief maakt voor elk pad dat met het eigen pad begint.

**Acceptatiecriteria:**
- Eigen security context `yiggle.dynamic_form_wizard_processing` (VIEW, EDIT, DELETE); vervangt `yiggle.dynamic_form_wizard_reports`. FW-504 vervalt (niet gereleased).
- Menu: één item met de subitems **Formulieren** en **Verwerking**; alleen het actieve subitem licht op, ook bij toevoegen en bewerken van een formulier.
- Tab **Overzicht**: status per signaal (wachtrij, consumer laatst actief, mislukte berichten, ontbrekende bevestigingen, openstaande betalingen) en een totaalstatus; doorvoer over 24 uur en 7 dagen.
- Tab **Mislukte berichten**: tijdstip, soort bericht, formulier, referentie, pogingen en foutmelding; opnieuw proberen (EDIT) en verwijderen (DELETE).
- Tab **Bevestiging ontbreekt**: afgeronde inschrijvingen zonder gelogde bevestiging, met bevestiging opnieuw versturen (EDIT op inzendingen).
- Messenger alleen via de interfaces (geen SQL op `messenger_messages`); transportnamen configureerbaar; een onleesbaar transport toont "onbekend" in plaats van een fout.
- Werkt met een cron-consumer op shared hosting; geen migratie. Geen antwoorden of e-mailadressen in beeld.
- Dit scherm is voor technisch beheer en is een bewuste uitzondering op de regel "geen technische termen".

**Afhankelijk van:** FW-501.
