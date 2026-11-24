<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Service;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;

/**
 * Adds overview fields and timeline events to the submission detail in the admin.
 */
#[AutoconfigureTag(self::TAG)]
interface SubmissionDetailContributorInterface
{
    public const string TAG = 'yiggle_form_wizard.submission_detail_contributor';

    /**
     * @return array<string, mixed> overview fields, added after `status`
     */
    public function overview(WizardSubmissionInterface $submission, string $locale): array;

    /**
     * @return list<array{string, \DateTimeImmutable}> events as [label key, moment]; the admin translates
     *         `yiggle_form_wizard.submissions.timeline.<key>`
     */
    public function timeline(WizardSubmissionInterface $submission): array;
}
