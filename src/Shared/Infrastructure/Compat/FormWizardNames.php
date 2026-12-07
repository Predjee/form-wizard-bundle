<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Compat;

/**
 * The class names from before the rename to Yiggle Hive (ADR 023), kept working until 2.0 as class_alias of the new
 * names. This is the only place old names may appear.
 *
 * @internal
 */
final class FormWizardNames
{
    public const string OLD_PREFIX = 'Yiggle\\FormWizardBundle\\';

    public const string NEW_PREFIX = 'Yiggle\\Hive\\';

    /**
     * Also the directory a host's template overrides lived in: templates/bundles/YiggleFormWizardBundle.
     */
    public const string OLD_BUNDLE_NAME = 'YiggleFormWizardBundle';

    /**
     * Also the old route loader type and translation domain.
     */
    public const string OLD_CONFIG_ROOT = 'yiggle_form_wizard';

    /**
     * The asset_mapper namespace of the bundle's styles and controllers before the rename.
     */
    public const string OLD_ASSET_NAMESPACE = 'yiggle/form-wizard-bundle';

    /**
     * Service ids, parameters and tags.
     */
    public const string OLD_ID_PREFIX = self::OLD_CONFIG_ROOT . '.';

    public const string NEW_ID_PREFIX = 'yiggle_hive.';

    /**
     * Console commands, old name => new name; cron jobs and deploy scripts call them by name.
     *
     * @var array<string, string>
     */
    public const array OLD_COMMANDS = [
        'yiggle:form-wizard:check' => 'yiggle:hive:check',
        'yiggle:form-wizard:validate' => 'yiggle:hive:validate',
        'yiggle:form-wizard:purge' => 'yiggle:hive:purge',
        'yiggle:form-wizard:purge-uploads' => 'yiggle:hive:purge-uploads',
        'yiggle:form-wizard:personal-data' => 'yiggle:hive:personal-data',
        'debug:form-wizard' => 'debug:hive',
    ];

    /**
     * Old names whose path changed too; every other old name keeps its path under the new prefix. Written as strings,
     * as Shared may not depend on other contexts; PublicApiTest checks that each one exists.
     *
     * @var array<string, string>
     */
    public const array MOVED = [
        'Yiggle\\FormWizardBundle\\YiggleFormWizardBundle' => 'Yiggle\\Hive\\YiggleHiveBundle',
        // The 0.5 and v0.4.2 names of types that moved before the rename.
        'Yiggle\\FormWizardBundle\\Message\\ProcessSubmission' => 'Yiggle\\Hive\\Submission\\Application\\Message\\ProcessSubmission',
        'Yiggle\\FormWizardBundle\\Form\\Application\\FieldType\\AsWizardFieldType' => 'Yiggle\\Hive\\Form\\Domain\\FieldType\\AsWizardFieldType',
        'Yiggle\\FormWizardBundle\\Commerce\\Infrastructure\\Symfony\\AsPaymentProvider' => 'Yiggle\\Hive\\Commerce\\Application\\Payment\\AsPaymentProvider',
        'Yiggle\\FormWizardBundle\\Submission\\UserInterface\\FieldType\\AbstractWizardFieldTypeHandler' => 'Yiggle\\Hive\\Form\\Domain\\FieldType\\AbstractWizardFieldTypeHandler',
    ];

    /**
     * Imported by released migrations, which are never edited (ADR 012); a deprecation there is noise the host
     * cannot fix.
     */
    private const array SILENT = [
        'Yiggle\\FormWizardBundle\\Shared\\Infrastructure\\Doctrine\\Migration\\MigrationSchema',
    ];

    /**
     * Released migrations keep their namespace, so their rows in doctrine_migration_versions keep matching.
     */
    private const string OLD_MIGRATIONS = self::OLD_PREFIX . 'Migrations\\';

    private static ?\Closure $autoloader = null;

    /**
     * @var array<string, true>
     */
    private static array $loading = [];

    public static function register(): void
    {
        if (self::$autoloader !== null) {
            return;
        }

        self::$autoloader = self::load(...);
        // Prepended, so it sees a Yiggle\Hive class before the class is loaded and can add its old names right after.
        spl_autoload_register(self::$autoloader, true, true);
    }

    /**
     * PHP never autoloads for a type declaration or instanceof, so the old names of a class are created as soon as the
     * class itself is loaded. An old name used before that loads its new class.
     */
    public static function load(string $name): void
    {
        if (str_starts_with($name, self::NEW_PREFIX)) {
            // Symfony's DebugClassLoader wraps every autoloader, this one too, so it can be reached again from below.
            if (isset(self::$loading[$name])) {
                return;
            }

            self::$loading[$name] = true;
            try {
                if (self::loadWithOtherAutoloaders($name)) {
                    self::aliasOldNames($name);
                }
            } finally {
                unset(self::$loading[$name]);
            }

            return;
        }

        $newName = self::newName($name);
        if ($newName === null || ! self::exists($newName, true)) {
            return;
        }

        if (! \in_array($name, self::SILENT, true)) {
            trigger_deprecation('yiggle/hive-bundle', '0.6', 'The "%s" class is deprecated, use "%s" instead; it will be removed in 2.0.', $name, $newName);
        }

        if (! self::exists($name, false)) {
            class_alias($newName, $name);
        }
    }

    public static function newName(string $oldName): ?string
    {
        if (isset(self::MOVED[$oldName])) {
            return self::MOVED[$oldName];
        }

        if (! str_starts_with($oldName, self::OLD_PREFIX) || str_starts_with($oldName, self::OLD_MIGRATIONS)) {
            return null;
        }

        return self::NEW_PREFIX . substr($oldName, \strlen(self::OLD_PREFIX));
    }

    /**
     * @return list<string> the old names that resolve to the given class
     */
    public static function oldNames(string $newName): array
    {
        $oldNames = array_keys(self::MOVED, $newName, true);
        if (str_starts_with($newName, self::NEW_PREFIX)) {
            $oldNames[] = self::OLD_PREFIX . substr($newName, \strlen(self::NEW_PREFIX));
        }

        return $oldNames;
    }

    /**
     * The old name of a service id, parameter or tag.
     */
    public static function oldId(string $id): ?string
    {
        return str_starts_with($id, self::NEW_ID_PREFIX) ? self::OLD_ID_PREFIX . substr($id, \strlen(self::NEW_ID_PREFIX)) : null;
    }

    /**
     * The current name of an old service id, parameter or tag.
     */
    public static function newId(string $oldId): ?string
    {
        return str_starts_with($oldId, self::OLD_ID_PREFIX) ? self::NEW_ID_PREFIX . substr($oldId, \strlen(self::OLD_ID_PREFIX)) : null;
    }

    /**
     * @return non-empty-list<string> the class name followed by its old names
     */
    public static function withOldNames(string $newName): array
    {
        return [$newName, ...self::oldNames($newName)];
    }

    private static function loadWithOtherAutoloaders(string $name): bool
    {
        foreach (spl_autoload_functions() as $autoloader) {
            if ($autoloader === self::$autoloader) {
                continue;
            }

            $autoloader($name);
            if (self::exists($name, false)) {
                return true;
            }
        }

        return false;
    }

    private static function aliasOldNames(string $newName): void
    {
        foreach (self::oldNames($newName) as $oldName) {
            if (! self::exists($oldName, false)) {
                class_alias($newName, $oldName, false);
            }
        }
    }

    private static function exists(string $name, bool $autoload): bool
    {
        return class_exists($name, $autoload) || interface_exists($name, $autoload) || trait_exists($name, $autoload);
    }
}
