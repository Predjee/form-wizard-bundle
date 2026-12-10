<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Domain\Model;

/**
 * @api
 * @use-only
 */
interface SubmissionFactoryInterface
{
    public function createNew(): SubmissionInterface;
}
