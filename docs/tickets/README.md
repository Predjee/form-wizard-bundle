# Tickets

Roadmap voor deze bundle, in uitvoervolgorde. Het nummer vooraan de bestandsnaam is de volgorde.

## Werkwijze voor de agent

1. Pak het **eerste ticket zonder vinkje** in de lijst hieronder. Sla nooit een ticket over.
2. Lees `AGENTS.md` en het ticketbestand. Lees daarna alleen de code die voor dit ticket nodig is.
3. Werk op de huidige branch (maak geen nieuwe branches, push nooit). Implementeer en draai alle checks uit `AGENTS.md` (`composer qa`).
4. Pas pas bij groene checks de checklist aan: zet `[x]` voor het ticket en maak **één commit per ticket** met de wijziging én de checklist, bericht: `feat(FW-xxx): <titel>` (of `fix(...)`).
5. Lukt een acceptatiecriterium niet, of is iets onduidelijk: stop, zet `[!]` met één regel uitleg achter het ticket en ga **niet** door naar het volgende.
6. Eén ticket per opdracht, tenzij expliciet om meer gevraagd wordt. Noem in je samenvatting een eventueel nodige Doctrine-migratie.

## Fase 1 · Veilig maken (release 0.4.x)

- [x] [FW-001 – Open redirect via return_to dichten](01-FW-001-open-redirect.md)
- [x] [FW-002 – Permissiecheck op admin-API en export](02-FW-002-admin-permissions.md)
- [x] [FW-003 – Minimum en maximum aantal rijen server-side afdwingen](03-FW-003-repeatable-row-limits.md)
- [x] [FW-004 – CSV/formula-injectie in export voorkomen](04-FW-004-csv-injection.md)
- [x] [FW-005 – Juiste eindstatus tonen na betaling](05-FW-005-payment-return-status.md)
- [x] [FW-006 – Webhook robuust maken](06-FW-006-webhook-robustness.md)
- [x] [FW-007 – Overige hardening](07-FW-007-hardening.md)

## Fase 2 · Regel-engine (release 0.5.0)

- [x] [FW-101 – Regel-engine (domein)](08-FW-101-condition-engine.md)
- [x] [FW-102 – Server-side afdwingen in formulier, prijs, mail en export](09-FW-102-condition-enforcement.md)
- [x] [FW-104 – Live tonen en verbergen in de frontend](10-FW-104-condition-frontend.md)
- [x] [FW-103 – Regelbouwer in de Sulu-admin (leek-vriendelijk)](11-FW-103-condition-builder-admin.md)
- [x] [FW-105 – Stappen overslaan](12-FW-105-skip-steps.md)
- [x] [FW-107 – Voorwaarden binnen een herhaalgroep-rij](12a-FW-107-repeatable-row-conditions.md)

## Fase 3 · Dynamische mails (release 0.5.0)

- [x] [FW-203 – Bon en betaalgegevens in de mail](13-FW-203-receipt-in-mail.md)
- [x] [FW-201 – Gegevens invoegen in onderwerp en tekst](14-FW-201-mail-variables.md)
- [x] [FW-202 – Aparte instellingen voor beheerder- en klantmail](15-FW-202-separate-mails.md)
- [x] [FW-204 – Extra ontvangers en teksten op basis van antwoorden](16-FW-204-conditional-mail.md)
- [x] [FW-205 – Mails per betaalstatus](17-FW-205-status-mails.md)
- [x] [FW-206 – Mailtemplate en branding](18-FW-206-mail-branding.md)

## Fase 4 · Velden en DX (release 0.6.0)

- [x] [FW-301 – Bestand uploaden](19-FW-301-file-upload.md)
- [x] [FW-302 – Tekst- of afbeeldingsblok](20-FW-302-content-block.md)
- [ ] [FW-303 – Verborgen veld en vooraf invullen via link](21-FW-303-hidden-prefill.md)
- [x] [FW-304 – Aantal × prijs](22-FW-304-quantity-price.md)
- [ ] [FW-602 – Testbetaalprovider voor lokaal en CI](23-FW-602-fake-payment-provider.md)
- [ ] [FW-603 – Maker- en debug-commands](24-FW-603-maker-commands.md)

## Fase 5 · Beheer (release 0.6.0)

- [~] [FW-503 – Spambescherming en rate limiting](25-FW-503-spam-protection.md)
- [~] [FW-501 – Inzendingen bekijken in Sulu](26-FW-501-submissions-admin.md) — lijst, zoeken en bevestiging opnieuw versturen klaar; open: filter op status/periode, detailweergave met tijdlijn, afgehandeld, verwijderen, interne notitie
- [~] [FW-502 – AVG: bewaartermijn en verwijderen](27-FW-502-gdpr-retention.md)
- [x] ~~[FW-504 – Rapportage met eigen recht](34-FW-504-reports.md)~~ — vervangen door FW-505
- [x] [FW-505 – Verwerkingsdashboard voor technisch beheer](35-FW-505-processing-dashboard.md)

## Fase 6 · Commerce en integratie (richting 1.0.0)

- [ ] [FW-401 – Kortingscodes](28-FW-401-discount-codes.md)
- [ ] [FW-402 – Capaciteit en sluitdatum](29-FW-402-capacity-deadline.md)
- [ ] [FW-403 – BTW en valuta](30-FW-403-vat-currency.md)
- [x] [FW-106 – Afhankelijke opties](31-FW-106-dependent-options.md)
- [ ] [FW-601 – Uitgaande webhooks](32-FW-601-outgoing-webhooks.md)
- [ ] [FW-604 – Twig-helper, publieke API en recipe](33-FW-604-twig-api-recipe.md)

## Polish backlog

Small UX improvements to pick up after the roadmap; no separate ticket files.

- [ ] Admin: visual polish of the visibility rule builder (spacing, alignment, Sulu styling).
- [ ] Website: let the `condition` controller switch "Next" to "Finish" live when every later step would be skipped by the current answers (the server already finishes correctly).
- [ ] Admin: preview on the email tab which receivers and extra texts apply for example answers (FW-204 follow-up; the rule summary covers it for now).
- [ ] Admin: show mail variables as label chips inside the text editor (CKEditor plugin) instead of `{{name}}` text.
