<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Adds sections and timeline events to the submission detail in the admin inbox.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface SubmissionDetailContributorInterface
{
    public const string TAG = 'yiggle_form_wizard.submission_detail_contributor';

    /**
     * @return list<SubmissionDetailSection> placed in the pane by their type, after the core sections of that type
     */
    public function sections(WizardSubmissionInterface $submission, string $locale): array;

    /**
     * @return list<array{string, \DateTimeImmutable}> events as [label key, moment]; the admin translates
     *         `yiggle_form_wizard.submission.timeline.<key>`
     */
    public function timeline(WizardSubmissionInterface $submission): array;
}
