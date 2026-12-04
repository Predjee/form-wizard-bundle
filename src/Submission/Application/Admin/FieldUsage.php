<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Receipt\StoredReceiptsInterface;

/**
 * What depends on a form's saved definition outside of it: stored answers, webhooks and orders. The builder warns
 * with it before a name changes (FW-909) or a price changes (FW-983); references inside the definition it reads from
 * the form itself.
 *
 * @internal
 */
final readonly class FieldUsage
{
    public function __construct(
        private SubmissionAnswerSourceInterface $answers,
        private StoredReceiptsInterface $receipts,
    ) {
    }

    /**
     * @return array{
     *     submissions: int,
     *     webhooks: int,
     *     orders: int,
     *     fields: list<array{id: string, step: string, name: string, submissions: int}>,
     * }
     */
    public function of(WizardFormInterface $form): array
    {
        $fields = [];
        foreach ($form->getOrderedSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $fields[] = [
                    'id' => $stepField->getUuid(),
                    'step' => $step->getUuid(),
                    'name' => $stepField->getField()->getName(),
                    'submissions' => 0,
                ];
            }
        }

        $submissions = 0;
        foreach ($this->answers->iterateAnswersByFormUuid($form->getUuid()) as $answers) {
            ++$submissions;
            foreach ($fields as $index => $field) {
                $stepAnswers = $answers[$field['step']] ?? null;
                if (\is_array($stepAnswers) && self::isAnswered($stepAnswers[$field['name']] ?? null)) {
                    ++$fields[$index]['submissions'];
                }
            }
        }

        return [
            'submissions' => $submissions,
            'webhooks' => \count($form->getWebhooks()),
            'orders' => $this->receipts->countForForm($form->getUuid()),
            'fields' => $fields,
        ];
    }

    private static function isAnswered(mixed $value): bool
    {
        return $value !== null && $value !== '' && $value !== [];
    }
}
