<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Overview;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\SettingsSummary;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * How a form stands (ADR 017): status, the blocks and warnings of every context and one summary per settings
 * section, all limited to what the current user may see.
 *
 * @internal
 */
final readonly class FormOverview
{
    /**
     * Tab key of *Steps & fields*, which is no settings tab.
     */
    public const string STEPS_TAB = 'steps';

    /**
     * @param iterable<FormOverviewBlockInterface> $blocks
     * @param iterable<FormOverviewWarningsInterface> $warnings
     */
    public function __construct(
        private FormSettingsSections $sections,
        #[AutowireIterator(FormOverviewBlockInterface::TAG)]
        private iterable $blocks = [],
        #[AutowireIterator(FormOverviewWarningsInterface::TAG)]
        private iterable $warnings = [],
    ) {
    }

    /**
     * @return array{status: string, openUntil: string|null, hasSteps: bool, blocks: object, warnings: list<array<string, mixed>>, summaries: object}
     */
    public function of(WizardFormInterface $form): array
    {
        $blocks = [];
        foreach ($this->blocks as $block) {
            $data = $block->read($form);
            if ($data !== null) {
                $blocks[$block::key()] = $data;
            }
        }

        $warnings = [];
        foreach ($this->warnings as $contributor) {
            foreach ($contributor->warnings($form) as $warning) {
                $warnings[] = $warning->toArray();
            }
        }

        return [
            'status' => $form->isPublished() ? 'online' : 'draft',
            'openUntil' => $form->getAvailabilitySettings()->getOpenUntil()?->format(\DATE_ATOM),
            'hasSteps' => $form->getOrderedSteps() !== [],
            'blocks' => (object) $blocks,
            'warnings' => $warnings,
            'summaries' => (object) $this->summariesByTab($form),
        ];
    }

    /**
     * @return array<string, array<string, array{key: string, parameters: object}>>
     */
    private function summariesByTab(WizardFormInterface $form): array
    {
        $byTab = [];
        foreach ($this->sections->summaries($form) as $sectionKey => $summary) {
            $byTab[$this->sections->tabOf($sectionKey)][$sectionKey] = self::summary($summary);
        }

        return $byTab;
    }

    /**
     * @return array{key: string, parameters: object}
     */
    private static function summary(SettingsSummary $summary): array
    {
        return [
            'key' => $summary->key,
            'parameters' => (object) $summary->parameters,
        ];
    }
}
