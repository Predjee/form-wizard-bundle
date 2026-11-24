<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Submission\Domain\Model\BaseWizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionFactoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal Creates instances of the configured submission model (`yiggle_form_wizard.objects.submission.model`).
 */
final readonly class WizardSubmissionFactory implements WizardSubmissionFactoryInterface
{
    /**
     * @param class-string<BaseWizardSubmission> $modelClass
     */
    public function __construct(
        #[Autowire(param: 'yiggle_form_wizard.model.submission.class')]
        private string $modelClass,
    ) {
    }

    #[\Override]
    public function createNew(): WizardSubmissionInterface
    {
        return new ($this->modelClass)();
    }
}
