<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use League\Flysystem\FilesystemOperator;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * FW-703i2b: the form owns no submission association; Submission removes them with the form.
 */
final class FormRemovalFunctionalTest extends FunctionalTestCase
{
    public function testRemovingAFormRemovesItsSubmissionsAndTheirFiles(): void
    {
        $removed = $this->persistForm('removed');
        $kept = $this->persistForm('kept');
        $this->persistSubmission($removed, 'gone-1');
        $this->persistSubmission($removed, 'gone-2');
        $this->persistSubmission($kept, 'stays');
        $this->writeUpload('gone-1');
        $this->writeUpload('stays');

        $forms = self::getContainer()->get(WizardFormRepositoryInterface::class);
        self::assertInstanceOf(WizardFormRepositoryInterface::class, $forms);
        $forms->remove($removed);
        $this->em->flush();
        $this->em->clear();

        self::assertNull($this->em->find(WizardForm::class, 'removed'));
        self::assertSame(['stays'], array_map(
            static fn (WizardSubmission $submission): string => $submission->getUuid(),
            $this->em->getRepository(WizardSubmission::class)->findAll(),
        ));
        self::assertFalse($this->filesystem()->fileExists('submissions/gone-1/file'));
        self::assertTrue($this->filesystem()->fileExists('submissions/stays/file'));
    }

    private function persistForm(string $uuid): WizardForm
    {
        $form = new WizardForm($uuid);
        $form->setTitle('Form ' . $uuid);
        $this->em->persist($form);
        $this->em->flush();

        return $form;
    }

    private function persistSubmission(WizardForm $form, string $uuid): void
    {
        $submission = new WizardSubmission($uuid);
        $submission->setForm($form);
        $submission->setStatus(SubmissionStatus::Completed);
        $this->em->persist($submission);
        $this->em->flush();
    }

    private function writeUpload(string $submissionUuid): void
    {
        $this->filesystem()->write('submissions/' . $submissionUuid . '/file', 'content');
    }

    private function filesystem(): FilesystemOperator
    {
        $filesystem = self::getContainer()->get('yiggle_form_wizard.uploads.filesystem');
        self::assertInstanceOf(FilesystemOperator::class, $filesystem);

        return $filesystem;
    }
}
