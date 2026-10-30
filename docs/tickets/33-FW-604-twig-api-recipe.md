# FW-604 – Twig-helper, publieke API en recipe

**Acceptatiecriteria:**
- `{{ form_wizard('uuid') }}` en een Twig-component `<twig:FormWizard id="…" />` om een wizard buiten Sulu-content te plaatsen.
- Publieke service `WizardFormProviderInterface` om formulieren en inzendingen op te halen vanuit eigen code.
- De `__trans__:`-magic string vervangen door `TranslatableMessage`.
- Field-config als value objects met PHPStan array shapes, in plaats van losse `$config['…'] ?? …`.
- Flex-recipe aangeboden aan `symfony/recipes-contrib`, zodat de custom recipe-endpoint niet meer nodig is.
- Upgrade-gids in `UPGRADE.md` voor elke BC-break uit deze roadmap.

**Afhankelijk van:** niets.
