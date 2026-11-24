# Flex recipe

The bundle's recipe lives in [symfony/recipes-contrib](https://github.com/symfony/recipes-contrib/tree/main/yiggle/form-wizard-bundle),
so no custom recipe endpoint is needed. This directory holds the next version (`0.6`) to propose there:

- fixes the `payment` key that recipe `0.2` nests under `notifiers` (an invalid configuration);
- drops `mollie.enabled` (Mollie is enabled when an API key is set);
- copies no `src/` directory;
- post-install steps for AssetMapper, Messenger and migrations instead of the Webpack import.

To propose it, copy `0.6/` to `yiggle/form-wizard-bundle/0.6/` in a fork of `symfony/recipes-contrib`
and open a pull request.
