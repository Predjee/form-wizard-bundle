<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Shared\Infrastructure\Sulu;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Shared\Application\Check\CheckResult;
use Yiggle\FormWizardBundle\Shared\Application\Check\SetupCheckInterface;

/**
 * The Sulu admin build contains the admin JavaScript of the bundle.
 *
 * @internal
 */
final readonly class AdminBuildCheck implements SetupCheckInterface
{
    private const string LABEL = 'Sulu admin build';

    /**
     * A view the bundle registers in `assets/admin`; it survives minification as a string.
     */
    private const string MARKER = 'yiggle_form_wizard.processing_overview';

    /**
     * The field type of the visual form builder, registered in `assets/admin/form/builder`.
     */
    private const string BUILDER_MARKER = 'fw_steps_builder';

    private const string FIX = 'Import the bundle in assets/admin/app.js and run bin/adminconsole sulu:admin:update-build.';

    /**
     * @param array{enable_sulu: bool, admin: array{form_editor: string}} $config
     */
    public function __construct(
        #[Autowire(param: 'kernel.project_dir')]
        private string $projectDir,
        #[Autowire(param: 'yiggle_form_wizard.config')]
        private array $config,
    ) {
    }

    #[\Override]
    public function check(): array
    {
        if (! $this->config['enable_sulu']) {
            return [CheckResult::skipped(self::LABEL, 'Sulu integration is disabled (enable_sulu: false).')];
        }

        $buildDir = $this->projectDir . '/public/build/admin';
        $manifest = @file_get_contents($buildDir . '/manifest.json');
        if ($manifest === false) {
            return [CheckResult::error(self::LABEL, 'No admin build found in public/build/admin. ' . self::FIX)];
        }

        $entries = json_decode($manifest, true);
        $mainJs = \is_array($entries) && \is_string($entries['main.js'] ?? null) ? basename($entries['main.js']) : null;
        $script = $mainJs !== null ? @file_get_contents($buildDir . '/' . $mainJs) : false;
        if ($script === false) {
            return [CheckResult::error(self::LABEL, 'The admin build has no readable main.js. ' . self::FIX)];
        }

        if (! str_contains($script, self::MARKER)) {
            return [CheckResult::error(self::LABEL, 'The admin build does not contain the bundle admin. ' . self::FIX)];
        }

        $builder = $this->config['admin']['form_editor'] === 'builder';
        if ($builder && ! str_contains($script, self::BUILDER_MARKER)) {
            return [CheckResult::error(self::LABEL, 'admin.form_editor is "builder", but the admin build has no form builder yet. ' . self::FIX)];
        }

        return [CheckResult::ok(self::LABEL, \sprintf(
            'The admin build contains the bundle admin (Steps tab: %s); rebuild it after a bundle update that changes assets/admin.',
            $builder ? 'form builder' : 'block editor',
        ))];
    }
}
