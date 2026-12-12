# Security policy

## Supported versions

| Version | Security fixes |
|---------|----------------|
| 1.x, latest minor release | Yes |
| 1.x, older minor releases | No: update to the latest minor release, it has no breaking changes |
| 0.x | No |

## Reporting a vulnerability

Please do not open a public issue. Report it privately through
[GitHub's private vulnerability reporting](https://github.com/Predjee/form-wizard-bundle/security/advisories/new)
with the affected version, the steps to reproduce and the impact you expect.

- You get an answer within 3 working days.
- We agree on a disclosure date with you, at most 90 days after the report; a fix usually ships much sooner.
- The fix ships in a patch release with a GitHub security advisory, and you are credited unless you prefer not to be.

## How the bundle guards itself

The security model is [ADR 006](docs/adr/006-security-model.md). Its *Enforcement* section lists the checks that fail
a build: query text must be literal, every unescaped template output and DOM sink is allowlisted, dependencies are
audited, and a nightly OWASP ZAP baseline scans the visitor routes.
