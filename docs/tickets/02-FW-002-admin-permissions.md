# FW-002 – Permissiecheck op admin-API en export

**Waarom:** `WizardFormAdminController` en `WizardSubmissionExportController` controleren geen Sulu-rechten. Elke ingelogde Sulu-gebruiker kan formulieren wijzigen of verwijderen en alle inzendingen (persoonsgegevens) exporteren.

**Wat:** koppel beide controllers aan de security context `FormWizardKeys::SECURITY_CONTEXT`.

**Acceptatiecriteria:**
- Lijst en detail vereisen VIEW, aanmaken ADD, wijzigen EDIT, verwijderen DELETE.
- CSV-export vereist een aparte permissie (eigen context `…_submissions` met VIEW), zodat redacteuren formulieren kunnen beheren zonder persoonsgegevens te zien.
- Gebruiker zonder recht krijgt 403; functionele test per endpoint.

**Technische hints:** implementeer `Sulu\Component\Security\SecuredControllerInterface` (`getSecurityContext()`, `getLocale()`), of `#[IsGranted]` met de Sulu security context. Registreer de extra context in `FormWizardAdmin::getSecurityContexts()`.

**Afhankelijk van:** niets.
