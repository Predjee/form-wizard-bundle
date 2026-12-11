<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\UserInterface\Controller\Admin;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;
use Yiggle\Hive\Submission\UserInterface\Controller\Admin\SubmissionFileDownloadController;
use Yiggle\Hive\Upload\Application\Storage\FileStorageInterface;
use Yiggle\Hive\Upload\Domain\Model\FileReference;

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
        $submission = new Submission(new Form('form-1'), 'sub-1');
        $submission->recordAnswers([
            'step' => [
                'upload' => [$file->toArray()],
            ],
        ], SearchText::none(), AnswerKeys::none());
        $submissions = $this->createStub(SubmissionRepositoryInterface::class);
        $submissions->method('findByUuid')->willReturn($submission);
        $storage = $this->createStub(FileStorageInterface::class);
        $storage->method('readStream')->willReturnCallback(static fn () => fopen('php://memory', 'rb'));

        $formAccess = $this->createStub(FormAccessInterface::class);
        $formAccess->method('isGranted')->willReturn(true);

        return new SubmissionFileDownloadController($submissions, $storage, $formAccess);
    }
}
