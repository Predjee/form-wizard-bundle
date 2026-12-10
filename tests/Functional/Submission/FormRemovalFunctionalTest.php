<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use League\Flysystem\FilesystemOperator;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

/**
 * The form owns no submission association; Submission removes them with the form.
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

        $forms = self::getContainer()->get(FormRepositoryInterface::class);
        self::assertInstanceOf(FormRepositoryInterface::class, $forms);
        $forms->remove($removed);
        $this->em->flush();
        $this->em->clear();

        self::assertNull($this->em->find(Form::class, 'removed'));
        self::assertSame(['stays'], array_map(
            static fn (Submission $submission): string => $submission->getUuid(),
            $this->em->getRepository(Submission::class)->findAll(),
        ));
        self::assertFalse($this->filesystem()->fileExists('submissions/gone-1/file'));
        self::assertTrue($this->filesystem()->fileExists('submissions/stays/file'));
    }

    private function persistForm(string $uuid): Form
    {
        $form = new Form($uuid);
        $form->setTitle('Form ' . $uuid);
        $this->em->persist($form);
        $this->em->flush();

        return $form;
    }

    private function persistSubmission(Form $form, string $uuid): void
    {
        $submission = new Submission($uuid);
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
        $filesystem = self::getContainer()->get('yiggle_hive.uploads.filesystem');
        self::assertInstanceOf(FilesystemOperator::class, $filesystem);

        return $filesystem;
    }
}
