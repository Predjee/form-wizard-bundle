<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;
use Yiggle\FormWizardBundle\Tests\Security\TestSecurityChecker;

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
            FormWizardKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'form detail requires view' => [
            'GET',
            '/admin/api/fw/forms/form-id',
            FormWizardKeys::SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'form creation requires add' => [
            'POST',
            '/admin/api/fw/forms',
            FormWizardKeys::SECURITY_CONTEXT,
            PermissionTypes::ADD,
        ];
        yield 'form update requires edit' => [
            'PUT',
            '/admin/api/fw/forms/form-id',
            FormWizardKeys::SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'form deletion requires delete' => [
            'DELETE',
            '/admin/api/fw/forms/form-id',
            FormWizardKeys::SECURITY_CONTEXT,
            PermissionTypes::DELETE,
        ];
        yield 'submission export requires separate view' => [
            'GET',
            '/admin/api/fw/forms/form-id/submissions.csv',
            FormWizardKeys::SUBMISSIONS_SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'submission list requires submission view' => [
            'GET',
            '/admin/api/fw/forms/form-id/submissions',
            FormWizardKeys::SUBMISSIONS_SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'resending a confirmation requires submission edit' => [
            'POST',
            '/admin/api/fw/submissions/submission-id/resend-confirmation',
            FormWizardKeys::SUBMISSIONS_SECURITY_CONTEXT,
            PermissionTypes::EDIT,
        ];
        yield 'report list requires report view' => [
            'GET',
            '/admin/api/fw/reports',
            FormWizardKeys::REPORTS_SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
        yield 'report rows require report view' => [
            'GET',
            '/admin/api/fw/reports/form-id/rows',
            FormWizardKeys::REPORTS_SECURITY_CONTEXT,
            PermissionTypes::VIEW,
        ];
    }
}
