<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Doctrine;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Submission\Domain\Model\BaseSubmission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionFactoryInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * @internal Creates instances of the configured submission model (`yiggle_hive.objects.submission.model`).
 */
final readonly class SubmissionFactory implements SubmissionFactoryInterface
{
    /**
     * @param class-string<BaseSubmission> $modelClass
     */
    public function __construct(
        #[Autowire(param: 'yiggle_hive.model.submission.class')]
        private string $modelClass,
    ) {
    }

    #[\Override]
    public function createNew(): SubmissionInterface
    {
        return new ($this->modelClass)();
    }
}
