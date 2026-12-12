<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Security\TestSecurityChecker;

final class FormObjectPermissionFunctionalTest extends FunctionalTestCase
{
    #[DataProvider('formAEndpoints')]
    public function testARoleWithoutAccessToAFormReachesNoneOfItsEndpoints(string $method, string $path): void
    {
        $this->createForms();
        $this->securityChecker()->denyObject('form-a');

        $this->request($method, $path);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function formAEndpoints(): iterable
    {
        yield 'form detail' => ['GET', '/admin/api/hive/forms/form-a'];
        yield 'form deletion' => ['DELETE', '/admin/api/hive/forms/form-a'];
        yield 'form overview' => ['GET', '/admin/api/hive/forms/form-a/overview'];
        yield 'field usage' => ['GET', '/admin/api/hive/forms/form-a/field-usage'];
        yield 'preview link' => ['GET', '/admin/api/hive/forms/form-a/preview-link'];
        yield 'test mail' => ['POST', '/admin/api/hive/forms/form-a/test-mail'];
        yield 'webhook deliveries' => ['GET', '/admin/api/hive/forms/form-a/webhook-deliveries'];
        yield 'webhook test message' => ['POST', '/admin/api/hive/forms/form-a/webhooks/hook/test'];
        yield 'webhook secret' => ['POST', '/admin/api/hive/forms/form-a/webhooks/hook/secret'];
        yield 'submissions list' => ['GET', '/admin/api/hive/forms/form-a/submissions'];
        yield 'inbox chip and counts' => ['GET', '/admin/api/hive/forms/form-a/submissions?chip=to_do'];
        yield 'csv export' => ['GET', '/admin/api/hive/forms/form-a/submissions.csv'];
        yield 'export options' => ['GET', '/admin/api/hive/forms/form-a/export-options'];
        yield 'submission detail' => ['GET', '/admin/api/hive/submissions/submission-a'];
        yield 'submission update' => ['PUT', '/admin/api/hive/submissions/submission-a'];
        yield 'submission deletion' => ['DELETE', '/admin/api/hive/submissions/submission-a'];
        yield 'confirmation resend' => ['POST', '/admin/api/hive/submissions/submission-a/resend-confirmation'];
        yield 'cancel options' => ['GET', '/admin/api/hive/submissions/submission-a/cancel'];
        yield 'cancellation' => ['POST', '/admin/api/hive/submissions/submission-a/cancel'];
        yield 'file download' => ['GET', '/admin/api/hive/submissions/submission-a/files/0123456789abcdef0123456789abcdef'];
    }

    public function testAFormUpdateIsRejectedWithoutAccessToTheForm(): void
    {
        $this->createForms();
        $this->request('GET', '/admin/api/hive/forms/form-a');
        $payload = (string) $this->client->getResponse()->getContent();
        $this->securityChecker()->denyObject('form-a');

        $this->request('PUT', '/admin/api/hive/forms/form-a', $payload);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testOtherFormsStayReachable(): void
    {
        $this->createForms();
        $this->securityChecker()->denyObject('form-a');

        $this->request('GET', '/admin/api/hive/forms/form-b');
        self::assertResponseIsSuccessful();

        $this->request('GET', '/admin/api/hive/forms/form-b/submissions');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('submission-b', (string) $this->client->getResponse()->getContent());

        $this->request('GET', '/admin/api/hive/submissions/submission-b');
        self::assertResponseIsSuccessful();
    }

    public function testWithoutFormPermissionsEverythingBehavesAsBefore(): void
    {
        $this->createForms();
        $this->client->disableReboot();

        $this->request('GET', '/admin/api/hive/forms/form-a/submissions');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('submission-a', (string) $this->client->getResponse()->getContent());
    }

    private function createForms(): void
    {
        $this->client->disableReboot();

        foreach (['a', 'b'] as $key) {
            $form = new Form('form-' . $key);
            $form->rename('Form ' . $key);
            $submission = new Submission($form, 'submission-' . $key);
            $submission->recordAnswers([], SearchText::none(), AnswerKeys::none());
            $this->em->persist($form);
            $this->em->persist($submission);
        }
        $this->em->flush();
    }

    private function securityChecker(): TestSecurityChecker
    {
        /** @var TestSecurityChecker $checker */
        $checker = static::getContainer()->get(TestSecurityChecker::class);

        return $checker;
    }

    private function request(string $method, string $path, string $content = '{}'): void
    {
        $this->client->request($method, $path, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: $content);
    }
}
