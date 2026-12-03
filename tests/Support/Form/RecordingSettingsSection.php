<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Form;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SecuredFormSettingsSectionInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSectionBuilder;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * A secured section with one value, counting its writes.
 */
final class RecordingSettingsSection implements SecuredFormSettingsSectionInterface
{
    public string $stored = 'stored';

    public int $writes = 0;

    /**
     * @var array<string, mixed>
     */
    public array $payload = [];

    public function __construct(
        private readonly string $context,
    ) {
    }

    #[\Override]
    public static function key(): string
    {
        return 'app.secured';
    }

    #[\Override]
    public static function payloadKeys(): array
    {
        return ['secured'];
    }

    #[\Override]
    public function securityContext(): string
    {
        return $this->context;
    }

    #[\Override]
    public function tab(): string
    {
        return FormSettingsTab::SETTINGS;
    }

    #[\Override]
    public function position(): int
    {
        return 100;
    }

    #[\Override]
    public function isAvailable(): bool
    {
        return true;
    }

    #[\Override]
    public function build(SettingsSectionBuilder $section): void
    {
    }

    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        return [
            'secured' => $this->stored,
        ];
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        ++$this->writes;
        $this->payload = $payload;
        if (\is_string($payload['secured'] ?? null)) {
            $this->stored = $payload['secured'];
        }
    }
}
