<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Doctrine;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Submission\Domain\Model\BaseWizardSubmission;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionFactoryInterface;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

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
