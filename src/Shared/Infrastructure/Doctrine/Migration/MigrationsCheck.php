<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Doctrine\Migration;

use Doctrine\Migrations\DependencyFactory;
use Yiggle\Hive\Shared\Application\Check\CheckResult;
use Yiggle\Hive\Shared\Application\Check\SetupCheckInterface;

/**
 * The bundle migrations are registered with DoctrineMigrationsBundle and all of them have run.
 *
 * @internal
 */
final readonly class MigrationsCheck implements SetupCheckInterface
{
    private const string LABEL = 'Database migrations';

    /**
     * Released migrations keep the namespace of the bundle's former name.
     */
    private const array NAMESPACES = ['Yiggle\\FormWizardBundle\\Migrations\\', 'Yiggle\\Hive\\Migrations\\'];

    private const string BASELINE = 'Version20260401000000';

    public function __construct(
        private ?DependencyFactory $migrations,
    ) {
    }

    #[\Override]
    public function check(): array
    {
        if ($this->migrations === null) {
            return [CheckResult::error(self::LABEL, 'DoctrineMigrationsBundle is not installed; install doctrine/doctrine-migrations-bundle so the bundle can register its migrations.')];
        }

        try {
            $registered = $this->bundleVersions($this->migrations->getMigrationRepository()->getMigrations()->getItems());
            if ($registered === []) {
                return [CheckResult::error(self::LABEL, 'The bundle migrations are not found; a "Yiggle\FormWizardBundle\Migrations" or "Yiggle\Hive\Migrations" entry in doctrine_migrations.migrations_paths points elsewhere. Remove it; the bundle registers its migrations itself.')];
            }

            $pending = $this->bundleVersions($this->migrations->getMigrationStatusCalculator()->getNewMigrations()->getItems());
            // The baseline skips itself on a database that predates it, and Doctrine does not record a skipped migration.
            if (\count($pending) < \count($registered)) {
                $pending = array_values(array_diff($pending, [self::BASELINE]));
            }
        } catch (\Throwable $e) {
            return [CheckResult::error(self::LABEL, 'Could not read the migration status: ' . $e->getMessage())];
        }

        if ($pending !== []) {
            return [CheckResult::error(self::LABEL, \sprintf('%d bundle migration(s) not executed (%s); run bin/console doctrine:migrations:migrate.', \count($pending), implode(', ', $pending)))];
        }

        return [CheckResult::ok(self::LABEL, \sprintf('All %d bundle migration(s) executed.', \count($registered)))];
    }

    /**
     * @param iterable<\Doctrine\Migrations\Metadata\AvailableMigration> $migrations
     * @return list<string>
     */
    private function bundleVersions(iterable $migrations): array
    {
        $versions = [];
        foreach ($migrations as $migration) {
            $version = (string) $migration->getVersion();
            foreach (self::NAMESPACES as $namespace) {
                if (str_starts_with($version, $namespace)) {
                    $versions[] = substr($version, \strlen($namespace));
                }
            }
        }

        return $versions;
    }
}
