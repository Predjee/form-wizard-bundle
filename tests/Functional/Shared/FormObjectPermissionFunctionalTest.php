<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Security\TestSecurityChecker;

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
        yield 'form detail' => ['GET', '/admin/api/fw/forms/form-a'];
        yield 'form deletion' => ['DELETE', '/admin/api/fw/forms/form-a'];
        yield 'form overview' => ['GET', '/admin/api/fw/forms/form-a/overview'];
        yield 'field usage' => ['GET', '/admin/api/fw/forms/form-a/field-usage'];
        yield 'preview link' => ['GET', '/admin/api/fw/forms/form-a/preview-link'];
        yield 'test mail' => ['POST', '/admin/api/fw/forms/form-a/test-mail'];
        yield 'webhook deliveries' => ['GET', '/admin/api/fw/forms/form-a/webhook-deliveries'];
        yield 'webhook test message' => ['POST', '/admin/api/fw/forms/form-a/webhooks/hook/test'];
        yield 'webhook secret' => ['POST', '/admin/api/fw/forms/form-a/webhooks/hook/secret'];
        yield 'submissions list' => ['GET', '/admin/api/fw/forms/form-a/submissions'];
        yield 'inbox chip and counts' => ['GET', '/admin/api/fw/forms/form-a/submissions?chip=to_do'];
        yield 'csv export' => ['GET', '/admin/api/fw/forms/form-a/submissions.csv'];
        yield 'export options' => ['GET', '/admin/api/fw/forms/form-a/export-options'];
        yield 'submission detail' => ['GET', '/admin/api/fw/submissions/submission-a'];
        yield 'submission update' => ['PUT', '/admin/api/fw/submissions/submission-a'];
        yield 'submission deletion' => ['DELETE', '/admin/api/fw/submissions/submission-a'];
        yield 'confirmation resend' => ['POST', '/admin/api/fw/submissions/submission-a/resend-confirmation'];
        yield 'file download' => ['GET', '/admin/api/fw/submissions/submission-a/files/0123456789abcdef0123456789abcdef'];
    }

    public function testAFormUpdateIsRejectedWithoutAccessToTheForm(): void
    {
        $this->createForms();
        $this->request('GET', '/admin/api/fw/forms/form-a');
        $payload = (string) $this->client->getResponse()->getContent();
        $this->securityChecker()->denyObject('form-a');

        $this->request('PUT', '/admin/api/fw/forms/form-a', $payload);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testOtherFormsStayReachable(): void
    {
        $this->createForms();
        $this->securityChecker()->denyObject('form-a');

        $this->request('GET', '/admin/api/fw/forms/form-b');
        self::assertResponseIsSuccessful();

        $this->request('GET', '/admin/api/fw/forms/form-b/submissions');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('submission-b', (string) $this->client->getResponse()->getContent());

        $this->request('GET', '/admin/api/fw/submissions/submission-b');
        self::assertResponseIsSuccessful();
    }

    public function testWithoutFormPermissionsEverythingBehavesAsBefore(): void
    {
        $this->createForms();
        $this->client->disableReboot();

        $this->request('GET', '/admin/api/fw/forms/form-a/submissions');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('submission-a', (string) $this->client->getResponse()->getContent());
    }

    private function createForms(): void
    {
        $this->client->disableReboot();

        foreach (['a', 'b'] as $key) {
            $form = new WizardForm('form-' . $key);
            $form->setTitle('Form ' . $key);
            $submission = new WizardSubmission('submission-' . $key);
            $submission->setForm($form);
            $submission->setData([]);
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
