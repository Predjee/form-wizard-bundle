<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Processing\Application\Admin\ProcessingAdminKeys;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Security\TestSecurityChecker;
use Yiggle\FormWizardBundle\Webhook\Application\Admin\WebhookAdminKeys;

final class AdminPermissionFunctionalTest extends FunctionalTestCase
{
    #[DataProvider('endpointProvider')]
    public function testEndpointReturnsForbiddenWithoutRequiredPermission(
        string $method,
        string $path,
        string $context,
        string $permission,
    ): void {
        $this->client->disableReboot();

        /** @var TestSecurityChecker $securityChecker */
        $securityChecker = static::getContainer()->get(TestSecurityChecker::class);
        $securityChecker->deny($context, $permission);

        $this->client->request(
            $method,
            $path,
            server: [
                'CONTENT_TYPE' => 'application/json',
            ],
            content: '{}'
        );

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function endpointProvider(): iterable
    {
        yield 'form list requires view' => [
            'GET',
            '/admin/api/fw/forms',
            FormAdminPermissions::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'form detail requires view' => [
            'GET',
            '/admin/api/fw/forms/form-id',
            FormAdminPermissions::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'form creation requires add' => [
            'POST',
            '/admin/api/fw/forms',
            FormAdminPermissions::SECURITY_CONTEXT,
            PermissionTypes::ADD,
        ];
        yield 'form update requires edit' => [
            'PUT',
            '/admin/api/fw/forms/form-id',
            FormAdminPermissions::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'form deletion requires delete' => [
            'DELETE',
            '/admin/api/fw/forms/form-id',
            FormAdminPermissions::SECURITY_CONTEXT,
            PermissionTypes::DELETE,
        ];
        yield 'field usage requires form view' => [
            'GET',
            '/admin/api/fw/forms/form-id/field-usage',
            FormAdminPermissions::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'option places require form view' => [
            'GET',
            '/admin/api/fw/forms/form-id/option-places',
            FormAdminPermissions::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'preview link requires form view' => [
            'GET',
            '/admin/api/fw/forms/form-id/preview-link',
            FormAdminPermissions::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'webhook deliveries require integrations view' => [
            'GET',
            '/admin/api/fw/forms/form-id/webhook-deliveries',
            WebhookAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'a webhook test message requires integrations edit' => [
            'POST',
            '/admin/api/fw/forms/form-id/webhooks/hook/test',
            WebhookAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'a new webhook secret requires integrations edit' => [
            'POST',
            '/admin/api/fw/forms/form-id/webhooks/hook/secret',
            WebhookAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'code series require payment view' => [
            'GET',
            '/admin/api/fw/discount-code-series',
            CommerceAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'a code series requires payment view' => [
            'GET',
            '/admin/api/fw/discount-code-series/series-id',
            CommerceAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'downloading the codes of a series requires payment view' => [
            'GET',
            '/admin/api/fw/discount-code-series/series-id/download',
            CommerceAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'creating a code series requires payment edit' => [
            'POST',
            '/admin/api/fw/discount-code-series',
            CommerceAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'changing a code series requires payment edit' => [
            'PUT',
            '/admin/api/fw/discount-code-series/series-id',
            CommerceAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'deleting a code series requires payment edit' => [
            'DELETE',
            '/admin/api/fw/discount-code-series/series-id',
            CommerceAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'discount codes require payment view' => [
            'GET',
            '/admin/api/fw/discount-codes',
            CommerceAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'a discount code requires payment view' => [
            'GET',
            '/admin/api/fw/discount-codes/code-id',
            CommerceAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'adding a discount code requires payment edit' => [
            'POST',
            '/admin/api/fw/discount-codes',
            CommerceAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'changing a discount code requires payment edit' => [
            'PUT',
            '/admin/api/fw/discount-codes/code-id',
            CommerceAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'removing a discount code requires payment edit' => [
            'DELETE',
            '/admin/api/fw/discount-codes/code-id',
            CommerceAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'submission export requires export permission' => [
            'GET',
            '/admin/api/fw/forms/form-id/submissions.csv',
            SubmissionAdminKeys::EXPORT_SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'export options require export permission' => [
            'GET',
            '/admin/api/fw/forms/form-id/export-options',
            SubmissionAdminKeys::EXPORT_SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'submission list requires submission view' => [
            'GET',
            '/admin/api/fw/forms/form-id/submissions',
            SubmissionAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'resending a confirmation requires submission edit' => [
            'POST',
            '/admin/api/fw/submissions/submission-id/resend-confirmation',
            SubmissionAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'processing overview requires processing view' => [
            'GET',
            '/admin/api/fw/processing',
            ProcessingAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'failed messages require processing view' => [
            'GET',
            '/admin/api/fw/processing/failed-messages',
            ProcessingAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'missing confirmations require processing view' => [
            'GET',
            '/admin/api/fw/processing/unconfirmed',
            ProcessingAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'retrying a failed message requires processing edit' => [
            'POST',
            '/admin/api/fw/processing/failed-messages/1/retry',
            ProcessingAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'removing a failed message requires processing delete' => [
            'DELETE',
            '/admin/api/fw/processing/failed-messages/1',
            ProcessingAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::DELETE,
        ];
    }
}
