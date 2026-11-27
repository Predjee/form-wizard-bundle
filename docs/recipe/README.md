# Flex recipe

The bundle's recipe lives in [symfony/recipes-contrib](https://github.com/symfony/recipes-contrib/tree/main/yiggle/form-wizard-bundle),
so no custom recipe endpoint is needed. This directory holds the version for 0.5 (`0.5`) to propose there. Compared to
recipe `0.2` it:

- nests `payment` under `commerce` (recipe `0.2` nests it under `notifiers`, an invalid configuration);
- drops `mollie.enabled` (Mollie is enabled when an API key is set);
- registers the bundle migrations in `doctrine_migrations.migrations_paths`;
- copies no `src/` directory;
- lists the post-install steps: migrations, admin build, Messenger routing and consumer, AssetMapper Stimulus
  controllers and `yiggle:form-wizard:check`, instead of a Webpack import.

To propose it, copy `0.5/` to `yiggle/form-wizard-bundle/0.5/` in a fork of `symfony/recipes-contrib` and open a pull
request. The config it copies must stay valid against `bin/console config:dump-reference yiggle_form_wizard`.
