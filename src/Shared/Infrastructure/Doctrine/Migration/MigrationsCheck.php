<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Infrastructure\Doctrine\Migration;

use Doctrine\Migrations\DependencyFactory;
use Yiggle\FormWizardBundle\Shared\Application\Check\CheckResult;
use Yiggle\FormWizardBundle\Shared\Application\Check\SetupCheckInterface;

/**
 * The bundle migrations are registered with DoctrineMigrationsBundle and all of them have run.
 *
 * @internal
 */
final readonly class MigrationsCheck implements SetupCheckInterface
{
    private const string LABEL = 'Database migrations';

    private const string NAMESPACE = 'Yiggle\\FormWizardBundle\\Migrations\\';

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
                return [CheckResult::error(self::LABEL, 'The bundle migrations are not found; a "Yiggle\FormWizardBundle\Migrations" entry in doctrine_migrations.migrations_paths points elsewhere. Remove it; the bundle registers its migrations itself.')];
            }

            $pending = $this->bundleVersions($this->migrations->getMigrationStatusCalculator()->getNewMigrations()->getItems());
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
            if (str_starts_with($version, self::NAMESPACE)) {
                $versions[] = substr($version, \strlen(self::NAMESPACE));
            }
        }

        return $versions;
    }
}
