<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Form;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Kernel\Security\TestSecurityChecker;

/**
 * The overview tab (ADR 017) shows only the blocks, warnings and summaries the user may see.
 */
final class FormOverviewFunctionalTest extends FunctionalTestCase
{
    private const string WARNING = 'yiggle_form_wizard.form.overview.warnings.';

    public function testANewFormShowsItsStateWarningsAndSummaries(): void
    {
        $overview = $this->overview($this->createForm([
            'status' => 'draft',
            'closeOnDate' => true,
            'openUntil' => '2020-01-01',
        ]));

        self::assertSame('draft', $overview['status']);
        self::assertFalse($overview['hasSteps']);
        self::assertSame([
            'taken' => 0,
            'max' => null,
        ], $overview['blocks']['registrations']);
        self::assertSame([
            'total' => 0,
            'items' => [],
        ], $overview['blocks']['latestSubmissions']);
        self::assertSame(
            [self::WARNING . 'draft', self::WARNING . 'no_steps', self::WARNING . 'no_receivers', self::WARNING . 'closed'],
            array_column($overview['warnings'], 'key'),
        );
        self::assertSame([
            'key' => self::WARNING . 'no_receivers',
            'tab' => 'emails',
            'section' => 'mail.admin_mail',
            'parameters' => [],
        ], $overview['warnings'][2]);
        self::assertArrayHasKey('form.privacy', $overview['summaries']['settings']);
        self::assertArrayHasKey('mail.sender', $overview['summaries']['emails']);
    }

    public function testNoSubmissionDataWithoutTheSubmissionsViewPermission(): void
    {
        $id = $this->createForm();
        $this->securityChecker()->deny(SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW);

        $overview = $this->overview($id);

        self::assertArrayNotHasKey('latestSubmissions', $overview['blocks']);
        self::assertArrayHasKey('registrations', $overview['blocks']);
    }

    public function testPaymentWithoutAProviderWarnsOnlyWhoMaySeePayment(): void
    {
        $id = $this->createForm([
            'paymentMode' => 'required',
            'paymentProvider' => null,
            'currency' => 'EUR',
            'fixedAmount' => '15',
        ]);

        $warning = array_values(array_filter($this->overview($id)['warnings'], static fn (array $warning): bool => $warning['key'] === self::WARNING . 'no_provider'));
        self::assertCount(1, $warning);
        self::assertSame('payment', $warning[0]['tab']);
        self::assertSame('commerce.payment', $warning[0]['section']);

        $this->securityChecker()->deny(CommerceAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW);
        $overview = $this->overview($id);
        self::assertNotContains(self::WARNING . 'no_provider', array_column($overview['warnings'], 'key'));
        self::assertArrayNotHasKey('commerce.payment_texts', $overview['summaries']['payment'] ?? []);
        self::assertArrayNotHasKey('commerce.discount_codes', $overview['summaries']['payment'] ?? []);
    }

    public function testSellingToBusinessesInTheEuWarnsAboutMissingFields(): void
    {
        $id = $this->createForm([
            'paymentMode' => 'required',
            'paymentProvider' => 'test',
            'currency' => 'EUR',
            'fixedAmount' => '15',
            'buyers' => 'businesses',
            'salesRegion' => 'eu',
        ]);

        $this->client->request('GET', '/admin/api/fw/forms/' . $id);
        self::assertSame(['businesses', 'eu'], [$this->json()['buyers'] ?? null, $this->json()['salesRegion'] ?? null]);

        $warnings = array_values(array_filter(
            $this->overview($id)['warnings'],
            static fn (array $warning): bool => str_starts_with((string) $warning['key'], self::WARNING . 'missing_role.'),
        ));
        self::assertSame([self::WARNING . 'missing_role.vat_number', self::WARNING . 'missing_role.billing_country'], array_column($warnings, 'key'));
        self::assertSame(['steps', 'steps'], array_column($warnings, 'tab'));
    }

    public function testTheOverviewNeedsTheFormViewPermission(): void
    {
        $id = $this->createForm();
        $this->securityChecker()->deny(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::VIEW);

        $this->client->request('GET', '/admin/api/fw/forms/' . $id . '/overview');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnUnknownFormIsNotFound(): void
    {
        $this->client->request('GET', '/admin/api/fw/forms/00000000-0000-0000-0000-000000000000/overview');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function createForm(array $settings = []): string
    {
        $this->client->disableReboot();
        $this->client->request('POST', '/admin/api/fw/forms', server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode([
            'title' => 'Overview',
            ...$settings,
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(201);
        $id = $this->json()['id'];
        self::assertIsString($id);

        return $id;
    }

    /**
     * @return array<string, mixed>
     */
    private function overview(string $id): array
    {
        $this->client->request('GET', '/admin/api/fw/forms/' . $id . '/overview');
        self::assertResponseIsSuccessful();

        return $this->json();
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    private function securityChecker(): TestSecurityChecker
    {
        $checker = static::getContainer()->get(TestSecurityChecker::class);
        \assert($checker instanceof TestSecurityChecker);

        return $checker;
    }
}
