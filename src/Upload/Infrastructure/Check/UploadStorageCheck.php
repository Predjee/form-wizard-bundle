<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Upload\Infrastructure\Check;

use League\Flysystem\FilesystemOperator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Shared\Application\Check\CheckResult;
use Yiggle\FormWizardBundle\Shared\Application\Check\SetupCheckInterface;

/**
 * The upload storage accepts writes, and a local upload directory is not served by the web server.
 *
 * @internal
 */
final readonly class UploadStorageCheck implements SetupCheckInterface
{
    private const string LABEL = 'Upload storage';

    /**
     * @param array{uploads: array{filesystem: ?string, directory: string}} $config
     */
    public function __construct(
        #[Autowire(service: 'yiggle_form_wizard.uploads.filesystem')]
        private FilesystemOperator $filesystem,
        #[Autowire(param: 'yiggle_form_wizard.config')]
        private array $config,
        #[Autowire(param: 'kernel.project_dir')]
        private string $projectDir,
    ) {
    }

    #[\Override]
    public function check(): array
    {
        $uploads = $this->config['uploads'];
        $storage = $uploads['filesystem'] !== null && $uploads['filesystem'] !== ''
            ? \sprintf('filesystem service "%s"', $uploads['filesystem'])
            : \sprintf('directory "%s"', $uploads['directory']);

        $probe = \sprintf('.form-wizard-check-%s', bin2hex(random_bytes(6)));
        try {
            $this->filesystem->write($probe, 'ok');
            $this->filesystem->delete($probe);
        } catch (\Throwable $e) {
            return [CheckResult::error(self::LABEL, \sprintf('Cannot write to the %s: %s. Make it writable for the web server and the console user.', $storage, $e->getMessage()))];
        }

        if ($storage === \sprintf('directory "%s"', $uploads['directory']) && $this->isPublic($uploads['directory'])) {
            return [CheckResult::warning(self::LABEL, \sprintf('The %s is inside public/, so uploads can be downloaded without a check; move yiggle_form_wizard.uploads.directory outside the webroot.', $storage))];
        }

        return [CheckResult::ok(self::LABEL, \sprintf('The %s is writable.', $storage))];
    }

    private function isPublic(string $directory): bool
    {
        $public = realpath($this->projectDir . '/public');
        $path = realpath($directory);

        return $public !== false && $path !== false && str_starts_with($path . \DIRECTORY_SEPARATOR, $public . \DIRECTORY_SEPARATOR);
    }
}
