<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Admin;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAdminSectionInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

final readonly class WizardFormAdminSections
{
    /**
     * @param iterable<WizardFormAdminSectionInterface> $sections
     */
    public function __construct(
        #[AutowireIterator(WizardFormAdminSectionInterface::TAG)]
        private iterable $sections = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function read(WizardFormInterface $form): array
    {
        $fields = [];
        foreach ($this->sections as $section) {
            $fields = [...$fields, ...$section->read($form)];
        }

        return $fields;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function write(WizardFormInterface $form, array $payload): void
    {
        foreach ($this->sections as $section) {
            $section->write($form, $payload);
        }
    }
}
