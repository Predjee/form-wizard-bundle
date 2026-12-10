<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Mail;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Commerce\CommerceFeature;
use Yiggle\Hive\Form\Application\Locale\FormLocale;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Mail\Application\Composition\MailAnswers;
use Yiggle\Hive\Mail\Application\Composition\MailConditions;
use Yiggle\Hive\Mail\Application\Composition\MailSender;
use Yiggle\Hive\Mail\Application\Composition\SubmissionMailComposer;
use Yiggle\Hive\Mail\Application\Port\MailContextProviderInterface;
use Yiggle\Hive\Mail\Application\Recipient\CustomerRecipientResolver;
use Yiggle\Hive\Mail\Application\Template\MailVariableBuilder;
use Yiggle\Hive\Mail\Infrastructure\Symfony\SubmissionMailer;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Upload\Application\Download\FileDownloadUrlGeneratorInterface;
use Yiggle\Hive\Upload\Application\Storage\WizardFileStorageInterface;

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
        $variables = new MailVariableBuilder($fieldValueMapper, $translator, $commerce, $contextProviders);

        return new SubmissionMailer(
            $mailer,
            new SubmissionMailComposer(
                $conditions,
                $variables,
                new \Yiggle\Hive\Submission\Application\Receipt\SubmissionReceipts($priceCalculator),
                $locale,
                new MailSender($defaultFromEmail, $defaultFromName),
                new MailAnswers($variables, $downloads),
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
