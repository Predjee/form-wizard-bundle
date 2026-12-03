<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\UserInterface\Admin\Resource;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * The form editor's own fields plus the values of every settings section (ADR 016).
 *
 * @internal
 */
final readonly class WizardFormResource implements \JsonSerializable
{
    /**
     * @param array<int, WizardStepResource> $steps
     * @param array<string, mixed> $sections values of the settings sections, see FormSettingsSectionInterface
     * @param list<string> $readOnly see FormSettingsSections::readOnly()
     * @param list<string> $hidden see FormSettingsSections::hidden()
     * @param array<string, SettingsSummary> $summaries see FormSettingsSections::summaries()
     */
    public function __construct(
        public string $id,
        public string $title,
        public array $steps,
        public int $revision = 1,
        private array $sections = [],
        private array $readOnly = [],
        private array $hidden = [],
        private array $summaries = [],
    ) {
    }

    /**
     * @param array<string, mixed> $sections
     * @param list<string> $readOnly
     * @param list<string> $hidden
     * @param array<string, SettingsSummary> $summaries
     */
    public static function fromEntity(WizardFormInterface $form, array $sections = [], array $readOnly = [], array $hidden = [], array $summaries = []): self
    {
        return new self(
            id: $form->getUuid(),
            title: $form->getTitle(),
            steps: array_map(WizardStepResource::fromEntity(...), $form->getOrderedSteps()),
            revision: $form->getRevision(),
            sections: $sections,
            readOnly: $readOnly,
            hidden: $hidden,
            summaries: $summaries,
        );
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return [
            ...$this->sections,
            'id' => $this->id,
            'title' => $this->title,
            'steps' => $this->steps,
            'revision' => $this->revision,
            FormSettingsSections::READ_ONLY_KEY => $this->readOnly,
            FormSettingsSections::HIDDEN_KEY => $this->hidden,
            FormSettingsSections::SUMMARIES_KEY => array_map(
                static fn (SettingsSummary $summary): array => [
                    'key' => $summary->key,
                    'parameters' => (object) $summary->parameters,
                ],
                $this->summaries,
            ),
        ];
    }
}
