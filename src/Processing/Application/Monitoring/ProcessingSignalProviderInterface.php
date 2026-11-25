<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Application\Monitoring;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Adds signals to the processing dashboard, after the signals of the background processing itself.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface ProcessingSignalProviderInterface
{
    public const string TAG = 'yiggle_form_wizard.processing_signal_provider';

    /**
     * @return list<Signal>
     */
    public function signals(\DateTimeImmutable $now): array;

    /**
     * @return array<string, int> thresholds the admin shows in the hints of these signals
     */
    public function thresholds(): array;
}
