<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Upload;

use Yiggle\FormWizardBundle\Application\Contract\WizardFileStorageInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Model\File\FileReference;

/**
 * @internal Moves the uploads of a finished form from temporary storage to the submission.
 */
final readonly class UploadFinalizer
{
    public const string FIELD_TYPE = 'file_upload';

    public function __construct(
        private WizardFileStorageInterface $storage,
    ) {
    }

    /**
     * @param array<string, array<string, mixed>> $data visible answers, keyed by step uuid
     * @return array<string, array<string, mixed>>
     */
    public function finalize(WizardFormInterface $form, array $data, string $submissionUuid): array
    {
        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $field = $stepField->getField();
                $name = $field->getName();
                if ($field->getType() !== self::FIELD_TYPE || ! isset($data[$step->getUuid()][$name])) {
                    continue;
                }

                $kept = array_filter(
                    FileReference::listFrom($data[$step->getUuid()][$name]),
                    fn (FileReference $file): bool => $this->storage->moveToSubmission($file->id, $submissionUuid),
                );
                $data[$step->getUuid()][$name] = array_values(array_map(static fn (FileReference $file): array => $file->toArray(), $kept));
            }
        }

        return $data;
    }
}
