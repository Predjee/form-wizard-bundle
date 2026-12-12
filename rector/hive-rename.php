<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Rector\Renaming\Rector\PropertyFetch\RenamePropertyRector;
use Rector\Renaming\ValueObject\RenameProperty;

/*
 * Renames the class and property names from before Yiggle Hive in a host, once, when upgrading to 0.6: add this set to the host's
 * rector.php with $rectorConfig->sets([__DIR__ . '/vendor/yiggle/hive-bundle/rector/hive-rename.php']).
 */
return static function (RectorConfig $rectorConfig): void {
    $oldPrefix = 'Yiggle\\FormWizardBundle\\';
    $newPrefix = 'Yiggle\\Hive\\';

    // Old names whose path changed too; every other old name keeps its path under the new prefix.
    $moved = [
        'Yiggle\\FormWizardBundle\\YiggleFormWizardBundle' => 'Yiggle\\Hive\\YiggleHiveBundle',
        // The 0.5 and v0.4.2 names of types that live in another context or namespace now.
        'Yiggle\\FormWizardBundle\\Message\\ProcessSubmission' => 'Yiggle\\Hive\\Submission\\Application\\Message\\ProcessSubmission',
        'Yiggle\\FormWizardBundle\\Form\\Application\\FieldType\\AsWizardFieldType' => 'Yiggle\\Hive\\Form\\Domain\\FieldType\\AsFieldType',
        'Yiggle\\FormWizardBundle\\Commerce\\Infrastructure\\Symfony\\AsPaymentProvider' => 'Yiggle\\Hive\\Payment\\Application\\AsPaymentProvider',
        'Yiggle\\FormWizardBundle\\Commerce\\Application\\Payment\\PaymentProviderInterface' => 'Yiggle\\Hive\\Payment\\Application\\PaymentProviderInterface',
        'Yiggle\\FormWizardBundle\\Commerce\\Domain\\Event\\WizardPaymentFailedEvent' => 'Yiggle\\Hive\\Payment\\Domain\\Event\\PaymentFailedEvent',
        'Yiggle\\FormWizardBundle\\Commerce\\Domain\\Event\\WizardPaymentInitiatedEvent' => 'Yiggle\\Hive\\Payment\\Domain\\Event\\PaymentInitiatedEvent',
        'Yiggle\\FormWizardBundle\\Commerce\\Domain\\Model\\PaymentMode' => 'Yiggle\\Hive\\Payment\\Domain\\Model\\PaymentMode',
        'Yiggle\\FormWizardBundle\\Commerce\\Domain\\Model\\PaymentSettings' => 'Yiggle\\Hive\\Payment\\Domain\\Model\\PaymentSettings',
        'Yiggle\\FormWizardBundle\\Commerce\\Domain\\Model\\PaymentStatus' => 'Yiggle\\Hive\\Payment\\Domain\\Model\\PaymentStatus',
        'Yiggle\\FormWizardBundle\\Commerce\\Domain\\Model\\SubmissionPayment' => 'Yiggle\\Hive\\Payment\\Domain\\Model\\SubmissionPayment',
        'Yiggle\\FormWizardBundle\\Commerce\\Domain\\Repository\\FormPaymentSettingsRepositoryInterface' => 'Yiggle\\Hive\\Payment\\Domain\\Repository\\FormPaymentSettingsRepositoryInterface',
        'Yiggle\\FormWizardBundle\\Commerce\\Domain\\Repository\\SubmissionPaymentRepositoryInterface' => 'Yiggle\\Hive\\Payment\\Domain\\Repository\\SubmissionPaymentRepositoryInterface',
        'Yiggle\\FormWizardBundle\\Mail\\Application\\Message\\SendStatusMail' => 'Yiggle\\Hive\\Notification\\Application\\Mail\\Message\\SendStatusMail',
        'Yiggle\\FormWizardBundle\\Mail\\Application\\Port\\SubmissionMailerInterface' => 'Yiggle\\Hive\\Notification\\Application\\Mail\\Port\\SubmissionMailerInterface',
        'Yiggle\\FormWizardBundle\\Mail\\Application\\Type\\LifecycleMailTypeProviderInterface' => 'Yiggle\\Hive\\Notification\\Application\\Mail\\Type\\LifecycleMailTypeProviderInterface',
        'Yiggle\\FormWizardBundle\\Webhook\\Application\\Message\\SendWebhook' => 'Yiggle\\Hive\\Notification\\Application\\Webhook\\Message\\SendWebhook',
        'Yiggle\\FormWizardBundle\\Submission\\UserInterface\\FieldType\\AbstractWizardFieldTypeHandler' => 'Yiggle\\Hive\\Form\\Domain\\FieldType\\AbstractFieldTypeHandler',
        // The 0.5 names of types renamed to the domain language.
        'Yiggle\\FormWizardBundle\\Form\\Application\\Admin\\WizardFormListColumnInterface' => 'Yiggle\\Hive\\Form\\Application\\Admin\\FormListColumnInterface',
        'Yiggle\\FormWizardBundle\\Form\\Application\\Validation\\InvalidWizardDefinition' => 'Yiggle\\Hive\\Form\\Application\\Validation\\InvalidFormDefinition',
        'Yiggle\\FormWizardBundle\\Form\\Domain\\FieldType\\WizardFieldTypeHandlerInterface' => 'Yiggle\\Hive\\Form\\Domain\\FieldType\\FieldTypeHandlerInterface',
        'Yiggle\\Hive\\Form\\Domain\\FieldType\\WebsiteFieldTypeInterface' => 'Yiggle\\Hive\\Submission\\UserInterface\\FieldType\\WebsiteFieldTypeInterface',
        'Yiggle\\FormWizardBundle\\Form\\Domain\\Model\\WizardField' => 'Yiggle\\Hive\\Form\\Domain\\Model\\Field',
        'Yiggle\\FormWizardBundle\\Form\\Domain\\Model\\WizardFormInterface' => 'Yiggle\\Hive\\Form\\Domain\\Model\\FormInterface',
        'Yiggle\\FormWizardBundle\\Form\\Domain\\Model\\WizardRenderVariant' => 'Yiggle\\Hive\\Form\\Domain\\Model\\RenderVariant',
        'Yiggle\\FormWizardBundle\\Form\\Domain\\Model\\WizardStep' => 'Yiggle\\Hive\\Form\\Domain\\Model\\Step',
        'Yiggle\\FormWizardBundle\\Form\\Domain\\Model\\WizardStepField' => 'Yiggle\\Hive\\Form\\Domain\\Model\\StepField',
        'Yiggle\\FormWizardBundle\\Form\\Domain\\Repository\\WizardFormRepositoryInterface' => 'Yiggle\\Hive\\Form\\Domain\\Repository\\FormRepositoryInterface',
        'Yiggle\\FormWizardBundle\\Form\\Infrastructure\\Doctrine\\WizardFormRepository' => 'Yiggle\\Hive\\Form\\Infrastructure\\Doctrine\\FormRepository',
        'Yiggle\\FormWizardBundle\\Submission\\Application\\Message\\CompleteWizard' => 'Yiggle\\Hive\\Submission\\Application\\Message\\CompleteSubmission',
        'Yiggle\\FormWizardBundle\\Submission\\Application\\Provider\\WizardFormProviderInterface' => 'Yiggle\\Hive\\Submission\\Application\\Provider\\FormProviderInterface',
        'Yiggle\\FormWizardBundle\\Submission\\Domain\\Event\\WizardSubmissionCompletedEvent' => 'Yiggle\\Hive\\Submission\\Domain\\Event\\SubmissionCompletedEvent',
        'Yiggle\\FormWizardBundle\\Submission\\Domain\\Event\\WizardSubmissionCreatedEvent' => 'Yiggle\\Hive\\Submission\\Domain\\Event\\SubmissionCreatedEvent',
        'Yiggle\\FormWizardBundle\\Submission\\Domain\\Model\\WizardSubmissionInterface' => 'Yiggle\\Hive\\Submission\\Domain\\Model\\SubmissionInterface',
        'Yiggle\\FormWizardBundle\\Submission\\Domain\\Repository\\WizardSubmissionRepositoryInterface' => 'Yiggle\\Hive\\Submission\\Domain\\Repository\\SubmissionRepositoryInterface',
        'Yiggle\\FormWizardBundle\\Submission\\Infrastructure\\Doctrine\\WizardSubmissionRepository' => 'Yiggle\\Hive\\Submission\\Infrastructure\\Doctrine\\SubmissionRepository',
        'Yiggle\\FormWizardBundle\\Submission\\UserInterface\\Controller\\Website\\WizardContentController' => 'Yiggle\\Hive\\Submission\\UserInterface\\Controller\\Website\\FormContentController',
        'Yiggle\\FormWizardBundle\\Form\\Domain\\Model\\WizardForm' => 'Yiggle\\Hive\\Form\\Domain\\Model\\Form',
        'Yiggle\\FormWizardBundle\\Submission\\Domain\\Model\\WizardSubmission' => 'Yiggle\\Hive\\Submission\\Domain\\Model\\Submission',
    ];

    $src = \dirname(__DIR__) . '/src';
    $renames = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php' || ! ctype_upper($file->getFilename()[0])) {
            continue;
        }

        $path = str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), \strlen($src) + 1));
        $renames[$oldPrefix . $path] = $newPrefix . $path;
    }

    $rectorConfig->ruleWithConfiguration(RenameClassRector::class, [...$renames, ...$moved]);

    // The form a message or event carries, under the old and the new class name as the class rename may run first.
    $formProperties = [];
    foreach ([
        'Yiggle\\FormWizardBundle\\Submission\\Domain\\Event\\WizardSubmissionCompletedEvent' => 'Yiggle\\Hive\\Submission\\Domain\\Event\\SubmissionCompletedEvent',
        'Yiggle\\FormWizardBundle\\Commerce\\Domain\\Event\\WizardPaymentFailedEvent' => 'Yiggle\\Hive\\Payment\\Domain\\Event\\PaymentFailedEvent',
        'Yiggle\\FormWizardBundle\\Submission\\Application\\Message\\CompleteWizard' => 'Yiggle\\Hive\\Submission\\Application\\Message\\CompleteSubmission',
    ] as $old => $new) {
        $formProperties[] = new RenameProperty($old, 'wizard', 'form');
        $formProperties[] = new RenameProperty($new, 'wizard', 'form');
    }
    $rectorConfig->ruleWithConfiguration(RenamePropertyRector::class, $formProperties);
};
