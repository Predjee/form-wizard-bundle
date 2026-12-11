<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Application\Admin\FormAdminPermissions;
use Yiggle\Hive\Notification\Application\Webhook\Admin\WebhookAdminKeys;
use Yiggle\Hive\Ordering\Application\Admin\OrderingAdminKeys;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;
use Yiggle\Hive\Processing\Application\Admin\ProcessingAdminKeys;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Security\TestSecurityChecker;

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
            '/admin/api/hive/forms',
            FormAdminPermissions::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'form detail requires view' => [
            'GET',
            '/admin/api/hive/forms/form-id',
            FormAdminPermissions::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'form creation requires add' => [
            'POST',
            '/admin/api/hive/forms',
            FormAdminPermissions::SECURITY_CONTEXT,
            PermissionTypes::ADD,
        ];
        yield 'form update requires edit' => [
            'PUT',
            '/admin/api/hive/forms/form-id',
            FormAdminPermissions::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'form deletion requires delete' => [
            'DELETE',
            '/admin/api/hive/forms/form-id',
            FormAdminPermissions::SECURITY_CONTEXT,
            PermissionTypes::DELETE,
        ];
        yield 'field usage requires form view' => [
            'GET',
            '/admin/api/hive/forms/form-id/field-usage',
            FormAdminPermissions::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'option places require form view' => [
            'GET',
            '/admin/api/hive/forms/form-id/option-places',
            FormAdminPermissions::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'preview link requires form view' => [
            'GET',
            '/admin/api/hive/forms/form-id/preview-link',
            FormAdminPermissions::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'webhook deliveries require integrations view' => [
            'GET',
            '/admin/api/hive/forms/form-id/webhook-deliveries',
            WebhookAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'a webhook test message requires integrations edit' => [
            'POST',
            '/admin/api/hive/forms/form-id/webhooks/hook/test',
            WebhookAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'a new webhook secret requires integrations edit' => [
            'POST',
            '/admin/api/hive/forms/form-id/webhooks/hook/secret',
            WebhookAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'code series require payment view' => [
            'GET',
            '/admin/api/hive/discount-code-series',
            PaymentAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'a code series requires payment view' => [
            'GET',
            '/admin/api/hive/discount-code-series/series-id',
            PaymentAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'downloading the codes of a series requires payment view' => [
            'GET',
            '/admin/api/hive/discount-code-series/series-id/download',
            PaymentAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'creating a code series requires payment edit' => [
            'POST',
            '/admin/api/hive/discount-code-series',
            PaymentAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'changing a code series requires payment edit' => [
            'PUT',
            '/admin/api/hive/discount-code-series/series-id',
            PaymentAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'deleting a code series requires payment edit' => [
            'DELETE',
            '/admin/api/hive/discount-code-series/series-id',
            PaymentAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'discount codes require payment view' => [
            'GET',
            '/admin/api/hive/discount-codes',
            PaymentAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'a discount code requires payment view' => [
            'GET',
            '/admin/api/hive/discount-codes/code-id',
            PaymentAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'adding a discount code requires payment edit' => [
            'POST',
            '/admin/api/hive/discount-codes',
            PaymentAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'changing a discount code requires payment edit' => [
            'PUT',
            '/admin/api/hive/discount-codes/code-id',
            PaymentAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'removing a discount code requires payment edit' => [
            'DELETE',
            '/admin/api/hive/discount-codes/code-id',
            PaymentAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'shop settings require their own view' => [
            'GET',
            '/admin/api/hive/shop-settings/shop',
            OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'saving shop settings requires their own edit' => [
            'PUT',
            '/admin/api/hive/shop-settings/shop',
            OrderingAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'submission export requires export permission' => [
            'GET',
            '/admin/api/hive/forms/form-id/submissions.csv',
            SubmissionAdminKeys::EXPORT_SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'export options require export permission' => [
            'GET',
            '/admin/api/hive/forms/form-id/export-options',
            SubmissionAdminKeys::EXPORT_SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'submission list requires submission view' => [
            'GET',
            '/admin/api/hive/forms/form-id/submissions',
            SubmissionAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'resending a confirmation requires submission edit' => [
            'POST',
            '/admin/api/hive/submissions/submission-id/resend-confirmation',
            SubmissionAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'cancelling a registration requires submission edit' => [
            'POST',
            '/admin/api/hive/submissions/submission-id/cancel',
            SubmissionAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'processing overview requires processing view' => [
            'GET',
            '/admin/api/hive/processing',
            ProcessingAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'failed messages require processing view' => [
            'GET',
            '/admin/api/hive/processing/failed-messages',
            ProcessingAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'missing confirmations require processing view' => [
            'GET',
            '/admin/api/hive/processing/unconfirmed',
            ProcessingAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'retrying a failed message requires processing edit' => [
            'POST',
            '/admin/api/hive/processing/failed-messages/1/retry',
            ProcessingAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'removing a failed message requires processing delete' => [
            'DELETE',
            '/admin/api/hive/processing/failed-messages/1',
            ProcessingAdminKeys::SECURITY_CONTEXT,
            PermissionTypes::DELETE,
        ];
    }
}
