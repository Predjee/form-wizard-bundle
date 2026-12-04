<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\UserInterface\Controller\Admin;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAccessInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\UserInterface\Controller\Admin\SubmissionFileDownloadController;
use Yiggle\FormWizardBundle\Upload\Application\Storage\WizardFileStorageInterface;
use Yiggle\FormWizardBundle\Upload\Domain\Model\FileReference;

final class SubmissionFileDownloadControllerTest extends TestCase
{
    public function testServesTheFileAsADownloadEvenWithCharactersTheAsciiFallbackRejects(): void
    {
        $file = FileReference::create('100% käse.pdf', 3, 'application/pdf');
        $response = $this->controller($file)('sub-1', $file->id);

        self::assertSame('application/octet-stream', $response->headers->get('Content-Type'));
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $disposition = (string) $response->headers->get('Content-Disposition');
        self::assertStringStartsWith('attachment; filename="100_ k_se.pdf"', $disposition);
        self::assertStringContainsString("filename*=utf-8''100%25%20k%C3%A4se.pdf", $disposition);
    }

    public function testAFileOfAnotherSubmissionIsNotFound(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller(FileReference::create('a.pdf', 3, 'application/pdf'))('sub-1', str_repeat('a', 32));
    }

    private function controller(FileReference $file): SubmissionFileDownloadController
    {
        $submission = new WizardSubmission('sub-1');
        $submission->setForm(new WizardForm('form-1'));
        $submission->setData([
            'step' => [
                'upload' => [$file->toArray()],
            ],
        ]);
        $submissions = $this->createStub(WizardSubmissionRepositoryInterface::class);
        $submissions->method('findByUuid')->willReturn($submission);
        $storage = $this->createStub(WizardFileStorageInterface::class);
        $storage->method('readStream')->willReturnCallback(static fn () => fopen('php://memory', 'rb'));

        $formAccess = $this->createStub(FormAccessInterface::class);
        $formAccess->method('isGranted')->willReturn(true);

        return new SubmissionFileDownloadController($submissions, $storage, $formAccess);
    }
}
