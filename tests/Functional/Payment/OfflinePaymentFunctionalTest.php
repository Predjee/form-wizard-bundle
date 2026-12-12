<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Payment;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Payment\PaymentLookup;

/**
 * Whether a form costs money follows from its prices, and the *Payment* tab only asks how visitors pay. A
 * volunteer organisation that collects in cash or by transfer sets nothing up and sees no warnings.
 */
final class OfflinePaymentFunctionalTest extends FunctionalTestCase
{
    use PaymentLookup;

    private const string ID = '0193a1b2-0000-7000-8000-0000000000a1';

    public function testAFormWithPricesPaidOfflineCompletesAtOnceWithoutWarnings(): void
    {
        $this->pricedWizard(new PaymentSettings());

        $crawler = $this->client->request('GET', '/_hive/form/' . self::ID);
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'hive_flow[0193a1b2-0000-7000-8000-0000000000a2][name]' => 'Ann',
            'hive_flow[0193a1b2-0000-7000-8000-0000000000a2][medal]' => '1',
        ]));

        $this->em->clear();
        $submissions = $this->em->getRepository(Submission::class)->findAll();
        self::assertCount(1, $submissions);
        self::assertSame(SubmissionStatus::Completed, $submissions[0]->getStatus());
        self::assertSame(300, $submissions[0]->getTotalAmountMinor());
        self::assertNull($this->payments()->latestOf($submissions[0]));

        $this->send('GET', '/admin/api/hive/forms/' . self::ID . '/overview');
        self::assertResponseIsSuccessful();
        $keys = array_column($this->json()['warnings'], 'key');
        self::assertSame([], array_values(array_filter(
            $keys,
            static fn (string $key): bool => str_contains($key, 'shop') || str_contains($key, 'provider') || str_contains($key, 'missing_role'),
        )));

        $this->send('GET', '/admin/api/hive/shop-settings/shop');
        self::assertFalse($this->json()['invoicesInUse']);
    }

    public function testThePaymentTabKnowsWhetherTheQuestionsCarryAPrice(): void
    {
        $this->pricedWizard(new PaymentSettings());
        $this->send('GET', '/admin/api/hive/forms/' . self::ID);
        self::assertTrue($this->json()['pricedFields']);
        self::assertSame('offline', $this->json()['paymentMode']);

        $this->send('POST', '/admin/api/hive/forms', [
            'title' => 'Free',
        ]);
        self::assertFalse($this->json()['pricedFields']);
    }

    public function testAFormPaidOnlineGoesOnlineOnlyWithAWayOfPaying(): void
    {
        $this->pricedWizard(new PaymentSettings(PaymentMode::Online), published: false);
        $form = $this->detail();

        $this->send('PUT', '/admin/api/hive/forms/' . self::ID, [
            ...$form,
            'status' => 'online',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('status', $this->json()['property']);

        $this->send('PUT', '/admin/api/hive/forms/' . self::ID, [
            ...$form,
            'status' => 'online',
            'paymentMode' => 'offline',
        ]);
        self::assertResponseIsSuccessful('Paying in cash or by transfer never blocks.');

        $this->send('PUT', '/admin/api/hive/forms/' . self::ID, [
            ...$this->detail(),
            'paymentMode' => 'online',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('paymentProvider', $this->json()['property']);

        $this->send('PUT', '/admin/api/hive/forms/' . self::ID, [
            ...$this->detail(),
            'paymentMode' => 'online',
            'paymentProvider' => FakePaymentProvider::ALIAS,
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame('online', $this->json()['paymentMode']);
    }

    /**
     * @param array<string, mixed>|null $payload
     */
    private function send(string $method, string $uri, ?array $payload = null): void
    {
        $this->client->request($method, $uri, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: $payload === null ? null : json_encode($payload, \JSON_THROW_ON_ERROR));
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

    /**
     * @return array<string, mixed>
     */
    private function detail(): array
    {
        $this->send('GET', '/admin/api/hive/forms/' . self::ID);
        self::assertResponseIsSuccessful();

        return $this->json();
    }

    private function pricedWizard(PaymentSettings $payment, bool $published = true): void
    {
        $this->client->disableReboot();
        $hiveForm = new Form(self::ID);
        $hiveForm->rename('Evening walk');
        $published ? $hiveForm->publish() : $hiveForm->unpublish();
        $this->em->persist(new FormPaymentSettings($hiveForm, $payment));
        $hiveForm->changeMailSettings($hiveForm->getMailSettings()->withDisableAdminMails(true)->withDisableCustomerMails(true));
        $step = new Step('0193a1b2-0000-7000-8000-0000000000a2');
        $step->retitle('Only');
        $hiveForm->addStep($step);

        $position = 0;
        foreach ([
            'name' => ['0193a1b2-0000-7000-8000-0000000000a3', 'text', []],
            'medal' => ['0193a1b2-0000-7000-8000-0000000000a4', 'checkbox_with_price', [
                'price' => '3.00',
            ]],
        ] as $name => [$uuid, $type, $config]) {
            $field = new Field($uuid);
            $field->rename($name);
            $field->relabel(ucfirst($name));
            $field->changeType($type);
            $field->configure($config);
            $link = new StepField($step, $field, $uuid);
            $link->placeAt($position++);
            $step->addStepField($link);
            $this->em->persist($field);
        }

        $this->em->persist($hiveForm);
        $this->em->flush();
    }
}
