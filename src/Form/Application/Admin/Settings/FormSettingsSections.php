<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Settings;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Reads and writes the values of every available settings section through the form resource.
 *
 * @internal
 */
final readonly class FormSettingsSections
{
    /**
     * @param iterable<FormSettingsSectionInterface> $sections
     */
    public function __construct(
        #[AutowireIterator(FormSettingsSectionInterface::TAG)]
        private iterable $sections = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function read(WizardFormInterface $form): array
    {
        $values = [];
        foreach ($this->available() as $section) {
            $values = [...$values, ...$section->read($form)];
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function write(WizardFormInterface $form, array $payload): void
    {
        foreach ($this->available() as $section) {
            $section->write($form, $payload);
        }
    }

    /**
     * Available sections of one tab, in position order.
     *
     * @return list<FormSettingsSectionInterface>
     */
    public function forTab(string $tab): array
    {
        $sections = array_values(array_filter(
            $this->available(),
            static fn (FormSettingsSectionInterface $section): bool => $section->tab() === $tab,
        ));
        usort($sections, static fn (FormSettingsSectionInterface $a, FormSettingsSectionInterface $b): int => [$a->position(), $a::key()] <=> [$b->position(), $b::key()]);

        return $sections;
    }

    /**
     * @return list<FormSettingsSectionInterface>
     */
    private function available(): array
    {
        $available = [];
        foreach ($this->sections as $section) {
            if ($section->isAvailable()) {
                $available[] = $section;
            }
        }

        return $available;
    }
}
