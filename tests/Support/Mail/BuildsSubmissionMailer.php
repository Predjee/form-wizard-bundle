<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Mail;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Form\Application\Locale\FormLocale;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Mail\Application\Composition\MailConditions;
use Yiggle\FormWizardBundle\Mail\Application\Composition\SubmissionMailComposer;
use Yiggle\FormWizardBundle\Mail\Application\Port\MailContextProviderInterface;
use Yiggle\FormWizardBundle\Mail\Application\Recipient\CustomerRecipientResolver;
use Yiggle\FormWizardBundle\Mail\Application\Template\MailVariableBuilder;
use Yiggle\FormWizardBundle\Mail\Infrastructure\Symfony\SubmissionMailer;
use Yiggle\FormWizardBundle\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\FormWizardBundle\Upload\Application\Download\FileDownloadUrlGeneratorInterface;
use Yiggle\FormWizardBundle\Upload\Application\Storage\WizardFileStorageInterface;

/**
 * Wires the mailer with its composer and resolvers the way the container does.
 */
trait BuildsSubmissionMailer
{
    /**
     * @param iterable<MailContextProviderInterface> $contextProviders
     */
    private static function submissionMailer(
        MailerInterface $mailer,
        FieldValueMapper $fieldValueMapper,
        TranslatorInterface $translator,
        string $defaultFromEmail,
        string $defaultFromName,
        ConditionEvaluatorInterface $conditionEvaluator,
        PriceCalculatorInterface $priceCalculator,
        ?WizardFileStorageInterface $files = null,
        ?FileDownloadUrlGeneratorInterface $downloads = null,
        CommerceFeature $commerce = new CommerceFeature(true),
        iterable $contextProviders = [],
    ): SubmissionMailer {
        $conditions = new MailConditions($conditionEvaluator);
        $locale = new FormLocale(new LocaleSwitcher('en', []), 'en');

        return new SubmissionMailer(
            $mailer,
            new SubmissionMailComposer(
                $conditions,
                new MailVariableBuilder($fieldValueMapper, $translator, $commerce, $contextProviders),
                new \Yiggle\FormWizardBundle\Submission\Application\Receipt\SubmissionReceipts($priceCalculator),
                $locale,
                $defaultFromEmail,
                $defaultFromName,
                downloads: $downloads,
                contextProviders: $contextProviders,
            ),
            new CustomerRecipientResolver($conditions),
            $conditions,
            $translator,
            $locale,
            $files,
        );
    }
}
