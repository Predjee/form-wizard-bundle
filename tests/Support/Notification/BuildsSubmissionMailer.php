<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Notification;

use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry;
use Yiggle\Hive\Form\Application\Locale\FormLocale;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Notification\Application\Mail\Composition\MailAnswers;
use Yiggle\Hive\Notification\Application\Mail\Composition\MailConditions;
use Yiggle\Hive\Notification\Application\Mail\Composition\MailSender;
use Yiggle\Hive\Notification\Application\Mail\Composition\SubmissionMailComposer;
use Yiggle\Hive\Notification\Application\Mail\Port\MailContextProviderInterface;
use Yiggle\Hive\Notification\Application\Mail\Recipient\CustomerRecipientResolver;
use Yiggle\Hive\Notification\Application\Mail\Template\MailVariableBuilder;
use Yiggle\Hive\Notification\Infrastructure\Mail\Symfony\SubmissionMailer;
use Yiggle\Hive\Pricing\Application\Mail\TotalMailContextProvider;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\UserInterface\FieldType\Handler\FileUploadFieldTypeHandler;
use Yiggle\Hive\Upload\Application\Download\FileDownloadUrlGeneratorInterface;
use Yiggle\Hive\Upload\Application\Storage\FileStorageInterface;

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
        ?FileStorageInterface $files = null,
        ?FileDownloadUrlGeneratorInterface $downloads = null,
        iterable $contextProviders = [new TotalMailContextProvider()],
    ): SubmissionMailer {
        $conditions = new MailConditions($conditionEvaluator);
        $locale = new FormLocale(new LocaleSwitcher('en', []), 'en');
        $variables = new MailVariableBuilder($fieldValueMapper, $translator, $contextProviders);

        return new SubmissionMailer(
            $mailer,
            new SubmissionMailComposer(
                $conditions,
                $variables,
                new \Yiggle\Hive\Submission\Application\Receipt\SubmissionReceipts($priceCalculator),
                $locale,
                new MailSender($defaultFromEmail, $defaultFromName),
                new MailAnswers($variables, new FieldTypeRegistry(new ServiceLocator([
                    CoreFieldType::FILE_UPLOAD => static fn (): FileUploadFieldTypeHandler => new FileUploadFieldTypeHandler(),
                ])), $downloads),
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
