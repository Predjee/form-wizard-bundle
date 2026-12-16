<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Form;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Yiggle\Hive\Form\Application\Admin\FormAdminPermissions;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;
use Yiggle\Hive\Shared\Domain\Tax\SupplyKind;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Kernel\Security\TestSecurityChecker;

/**
 * The overview tab shows only the blocks, warnings and summaries the user may see.
 */
final class FormOverviewFunctionalTest extends FunctionalTestCase
{
    private const string WARNING = 'yiggle_hive.form.overview.warnings.';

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
            [self::WARNING . 'draft', self::WARNING . 'no_steps', self::WARNING . 'closed', self::WARNING . 'no_receivers', self::WARNING . 'no_customer_address'],
            array_column($overview['warnings'], 'key'),
        );
        self::assertSame([
            'key' => self::WARNING . 'no_receivers',
            'tab' => 'emails',
            'section' => 'mail.admin_mail',
            'parameters' => [
                'state' => 'missing',
                'to' => '',
                'more' => 0,
            ],
        ], $overview['warnings'][3]);
        self::assertSame('missing', $overview['summaries']['emails']['mail.admin_mail']['parameters']['state']);
        self::assertArrayHasKey('form.privacy', $overview['summaries']['settings']);
        self::assertArrayHasKey('mail.sender', $overview['summaries']['emails']);
    }

    public function testTheLatestSubmissionsNameThePerson(): void
    {
        $id = $this->createForm();
        $form = $this->em->find(Form::class, $id);
        self::assertInstanceOf(Form::class, $form);
        $step = new Step('about');
        $form->addStep($step);
        foreach ([
            'voornaam' => 'Voornaam',
            'achternaam' => 'Achternaam',
        ] as $name => $label) {
            $field = new Field($name . '-field');
            $field->rename($name);
            $field->relabel($label);
            $field->changeType('text');
            $step->addStepField(new StepField($step, $field));
            $this->em->persist($field);
        }
        $submission = new Submission($form, 'latest');
        $submission->recordAnswers([
            'about' => [
                'voornaam' => 'Anna',
                'achternaam' => 'de Vries',
            ],
        ], SearchText::none(), AnswerKeys::none());
        $this->em->persist($submission);
        $this->em->flush();

        $latest = $this->overview($id)['blocks']['latestSubmissions'];

        self::assertSame(1, $latest['total']);
        self::assertSame(['latest', 'Anna de Vries'], [$latest['items'][0]['id'], $latest['items'][0]['person']]);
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
            'paymentMode' => 'online',
            'paymentProvider' => null,
            'currency' => 'EUR',
            'fixedAmount' => '15',
        ]);

        $warning = array_values(array_filter($this->overview($id)['warnings'], static fn (array $warning): bool => $warning['key'] === self::WARNING . 'no_provider'));
        self::assertCount(1, $warning);
        self::assertSame('payment', $warning[0]['tab']);
        self::assertSame('commerce.payment', $warning[0]['section']);

        $this->securityChecker()->deny(PaymentAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW);
        $overview = $this->overview($id);
        self::assertNotContains(self::WARNING . 'no_provider', array_column($overview['warnings'], 'key'));
        self::assertArrayNotHasKey('commerce.payment_texts', $overview['summaries']['payment'] ?? []);
        self::assertArrayNotHasKey('commerce.discount_codes', $overview['summaries']['payment'] ?? []);
    }

    public function testSellingToBusinessesInTheEuWarnsAboutMissingFields(): void
    {
        $id = $this->createForm([
            'paymentMode' => 'online',
            'paymentProvider' => 'test',
            'currency' => 'EUR',
            'fixedAmount' => '15',
            'customers' => 'own',
            'buyers' => 'businesses',
            'salesRegion' => 'abroad',
        ]);

        $this->client->request('GET', '/admin/api/hive/forms/' . $id);
        self::assertSame(['businesses', 'abroad'], [$this->json()['buyers'] ?? null, $this->json()['salesRegion'] ?? null]);

        // A ticket, the default: a VAT number never changes its VAT, so only the country is missing.
        self::assertSame([self::WARNING . 'missing_role.billing_country'], array_column($this->missingRoles($id), 'key'));

        $form = $this->em->find(Form::class, $id);
        self::assertInstanceOf(Form::class, $form);
        $step = new Step('service-step');
        $form->addStep($step);
        $field = new Field('advice');
        $field->rename('advice');
        $field->configure([
            SupplyKind::CONFIG_KEY => SupplyKind::Service->value,
        ]);
        $step->addStepField(new StepField($step, $field));
        $this->em->persist($step);
        $this->em->persist($field);
        $this->em->flush();
        $this->em->clear();

        $warnings = $this->missingRoles($id);
        self::assertSame([self::WARNING . 'missing_role.tax_id', self::WARNING . 'missing_role.billing_country'], array_column($warnings, 'key'));
        self::assertSame(['steps', 'steps'], array_column($warnings, 'tab'));
    }

    public function testTheOverviewNeedsTheFormViewPermission(): void
    {
        $id = $this->createForm();
        $this->securityChecker()->deny(FormAdminPermissions::SECURITY_CONTEXT, PermissionTypes::VIEW);

        $this->client->request('GET', '/admin/api/hive/forms/' . $id . '/overview');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnUnknownFormIsNotFound(): void
    {
        $this->client->request('GET', '/admin/api/hive/forms/00000000-0000-0000-0000-000000000000/overview');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function missingRoles(string $id): array
    {
        return array_values(array_filter(
            $this->overview($id)['warnings'],
            static fn (array $warning): bool => str_starts_with((string) $warning['key'], self::WARNING . 'missing_role.'),
        ));
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function createForm(array $settings = []): string
    {
        $this->client->disableReboot();
        $this->client->request('POST', '/admin/api/hive/forms', server: [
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
        $this->client->request('GET', '/admin/api/hive/forms/' . $id . '/overview');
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
