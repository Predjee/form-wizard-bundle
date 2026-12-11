<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Composition;

use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Form\Domain\FieldType\FileAnswerInterface;
use Yiggle\Hive\Form\Domain\FieldType\FileUploadAdminMail;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Notification\Application\Mail\Template\MailVariableBuilder;
use Yiggle\Hive\Submission\Application\Security\UrlOrigin;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Upload\Application\Download\FileDownloadUrlGeneratorInterface;
use Yiggle\Hive\Upload\Domain\Model\FileReference;

/**
 * The answers a mail repeats, as the form's mail settings choose them per field, and the uploaded files it links
 * or attaches.
 *
 * @internal
 */
final readonly class MailAnswers
{
    public function __construct(
        private MailVariableBuilder $variables,
        private FieldTypeRegistryInterface $fieldTypes,
        private ?FileDownloadUrlGeneratorInterface $downloads = null,
    ) {
    }

    /**
     * @param array<string, array<string, mixed>> $visibleData
     *
     * @return list<array{label: string, value: string, width: int, files: list<array{name: string, url: string|null}>|null}>
     */
    public function fields(FormInterface $wizard, SubmissionInterface $submission, array $visibleData, bool $isAdmin): array
    {
        $fields = [];
        foreach ($wizard->getSteps() as $step) {
            $stepData = $visibleData[$step->getUuid()] ?? [];
            if (! \is_array($stepData)) {
                continue;
            }
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $name = $field->getName();
                if (! ($isAdmin ? $stepField->isIncludeInAdminMail() : $stepField->isIncludeInCustomerMail()) || ! \array_key_exists($name, $stepData)) {
                    continue;
                }
                $fields[] = [
                    'label' => $field->getLabel() ?: $name,
                    'value' => $this->variables->displayValue($field, $stepData[$name]),
                    'width' => $stepField->getWidth() ?: 12,
                    'files' => $this->fileLinks($field->getType(), $field->getConfig(), $stepData[$name], $submission, $isAdmin),
                ];
            }
        }

        return $fields;
    }

    /**
     * The uploads the admin mail carries as attachments.
     *
     * @param array<string, array<string, mixed>> $visibleData
     *
     * @return list<FileReference>
     */
    public function attachments(FormInterface $wizard, array $visibleData): array
    {
        $attachments = [];
        foreach ($wizard->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                if ($this->fileAnswer($field->getType())?->adminMail($field->getConfig()) === FileUploadAdminMail::Attachment) {
                    $attachments = [...$attachments, ...FileReference::listFrom($visibleData[$step->getUuid()][$field->getName()] ?? null)];
                }
            }
        }

        return $attachments;
    }

    /**
     * Admins get a download link per uploaded file; the customer only sees the file names.
     *
     * @param array<string, mixed> $config
     *
     * @return list<array{name: string, url: string|null}>|null
     */
    private function fileLinks(string $type, array $config, mixed $value, SubmissionInterface $submission, bool $isAdmin): ?array
    {
        $files = $this->fileAnswer($type);
        if ($files === null) {
            return null;
        }

        $origin = UrlOrigin::of($submission->getReturnUrl());

        return array_map(fn (FileReference $file): array => [
            'name' => $file->name,
            'url' => $isAdmin && $files->adminMail($config) !== FileUploadAdminMail::Attachment ? $this->downloads?->generate($submission->getUuid(), $file->id, $origin) : null,
        ], FileReference::listFrom($value));
    }

    private function fileAnswer(string $type): ?FileAnswerInterface
    {
        $handler = $this->fieldTypes->has($type) ? $this->fieldTypes->get($type) : null;

        return $handler instanceof FileAnswerInterface ? $handler : null;
    }
}
