# Upgrading

> **Who is this for:** site builders moving to a newer version.
> **What you will know:** where the upgrade steps are and how to apply them safely.

The steps per version are in [UPGRADE.md](../../UPGRADE.md); what changed is in [CHANGELOG.md](../../CHANGELOG.md).
Read the section of every version between yours and the new one.

Back up the database first: a migration cannot always be rolled back, and restoring the backup is the way back.
From 1.0 on, a minor or patch release never needs code changes; only a major release can break things.

After every update:

```bash
composer update yiggle/hive-bundle
bin/console doctrine:migrations:migrate
cd assets/admin && rm -rf node_modules/@yiggle && npm install && cd ../..
bin/adminconsole sulu:admin:update-build
bin/console yiggle:hive:check
```

npm keeps a copied `file:` package without a version, so remove the copy before `npm install`; otherwise the admin
stays as it was.

Let the worker finish the queued messages before you deploy a version that renames message classes; UPGRADE.md says
when that is the case. Restart the worker after the deploy so it runs the new code.
