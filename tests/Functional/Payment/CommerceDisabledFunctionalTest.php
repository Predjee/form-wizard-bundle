<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Payment;

use Symfony\Component\Routing\RouterInterface;
use Yiggle\Hive\Form\Application\Pricing\NullPriceCalculator;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Payment\Application\PaymentInitiatorInterface;
use Yiggle\Hive\Payment\Application\PaymentProviderRegistry;
use Yiggle\Hive\Payment\Application\PaymentStatusProcessor;
use Yiggle\Hive\Payment\Domain\Model\FormPaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Payment\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Pricing\Application\PriceCalculator;
use Yiggle\Hive\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\Hive\Submission\Application\Completion\DirectCompletionGate;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Kernel\CommerceDisabledTestKernel;

final class CommerceDisabledFunctionalTest extends FunctionalTestCase
{
    public function testContainerHasNoCommerceServices(): void
    {
        $container = self::getContainer();

        foreach ([PaymentProviderRegistry::class, PaymentStatusProcessor::class, PriceCalculator::class, PaymentInitiatorInterface::class, FakePaymentProvider::class] as $id) {
            self::assertFalse($container->has($id), $id . ' should not be registered');
        }
        self::assertInstanceOf(NullPriceCalculator::class, $container->get(PriceCalculatorInterface::class));
        self::assertInstanceOf(DirectCompletionGate::class, $container->get(CompletionGateInterface::class));
    }

    public function testPaymentRoutesDoNotExist(): void
    {
        $router = self::getContainer()->get(RouterInterface::class);
        self::assertInstanceOf(RouterInterface::class, $router);
        $routes = $router->getRouteCollection();

        foreach (['hive_pay', 'hive_payment_webhook', 'hive_fake_payment'] as $name) {
            self::assertNull($routes->get($name), $name . ' should not be routed');
        }
        self::assertNotNull($routes->get('hive_form'));
    }

    public function testFormWithAnEarlierPriceFieldCompletesWithoutPayment(): void
    {
        $this->paidWizard();

        $crawler = $this->client->request('GET', '/_hive/form/priced');
        self::assertResponseIsSuccessful();

        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'hive_flow[only][name]' => 'Ann',
            'hive_flow[only][tshirt]' => '1',
        ]));

        $submissions = $this->em->getRepository(Submission::class)->findAll();
        self::assertCount(1, $submissions);
        self::assertSame(SubmissionStatus::Completed, $submissions[0]->getStatus());
        self::assertSame(0, $submissions[0]->getTotalAmountMinor());
        self::assertSame(0, $this->em->getRepository(SubmissionPayment::class)->count());
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return CommerceDisabledTestKernel::class;
    }

    private function paidWizard(): void
    {
        $this->client->disableReboot();
        $hiveForm = new Form('priced');
        $hiveForm->rename('Priced');
        $this->em->persist(new FormPaymentSettings($hiveForm, new PaymentSettings(paymentMode: PaymentMode::Online)));
        $hiveForm->changeMailSettings($hiveForm->getMailSettings()->withDisableAdminMails(true));
        $hiveForm->changeMailSettings($hiveForm->getMailSettings()->withDisableCustomerMails(true));
        $step = new Step('only');
        $step->retitle('Only');
        $hiveForm->addStep($step);

        $position = 0;
        foreach ([
            'name' => ['text', []],
            'tshirt' => [
                'checkbox_with_price', [
                    'price' => '12.50',
                ]],
        ] as $name => [$type, $config]) {
            $field = new Field($name . '-field');
            $field->rename($name);
            $field->relabel(ucfirst($name));
            $field->changeType($type);
            $field->configure($config);
            $link = new StepField($step, $field);
            $link->placeAt($position++);
            $step->addStepField($link);
            $this->em->persist($field);
        }

        $this->em->persist($hiveForm);
        $this->em->flush();
    }
}
