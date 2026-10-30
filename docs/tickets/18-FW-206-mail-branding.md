# FW-206 – Mailtemplate en branding

**Acceptatiecriteria:**
- Bundle-config: `mail.brand_color`, `mail.logo_url`, `mail.footer_text`; per formulier te overschrijven. Hardcoded `#a3c644` en fallback "Yiggle" verdwijnen.
- Template overschrijfbaar via de standaard Symfony-bundle-override, gedocumenteerd in README.
- Optioneel per formulier een eigen Twig-template kiezen uit een lijst die de developer in config registreert (beheerder kiest op naam, ziet geen paden).
- Knop **Testmail naar mij sturen** in de admin, met voorbeelddata.
- Plain-text versie wordt automatisch meegestuurd.

**Afhankelijk van:** FW-202.
