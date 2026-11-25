<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use Symfony\Component\Routing\RouterInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistry;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentStatusProcessor;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\WizardPaymentInitiatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Pricing\PriceCalculator;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\FormWizardBundle\Form\Application\Pricing\NullPriceCalculator;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\FormWizardBundle\Submission\Application\Completion\DirectCompletionGate;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Kernel\CommerceDisabledTestKernel;

final class CommerceDisabledFunctionalTest extends FunctionalTestCase
{
    public function testContainerHasNoCommerceServices(): void
    {
        $container = self::getContainer();

        foreach ([PaymentProviderRegistry::class, PaymentStatusProcessor::class, PriceCalculator::class, WizardPaymentInitiatorInterface::class, FakePaymentProvider::class] as $id) {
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

        foreach (['fw_wizard_pay', 'fw_wizard_payment_webhook', 'fw_fake_payment'] as $name) {
            self::assertNull($routes->get($name), $name . ' should not be routed');
        }
        self::assertNotNull($routes->get('fw_wizard'));
    }

    public function testFormWithAnEarlierPriceFieldCompletesWithoutPayment(): void
    {
        $this->paidWizard();

        $crawler = $this->client->request('GET', '/_wizard/priced');
        self::assertResponseIsSuccessful();

        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'wizard_flow[only][name]' => 'Ann',
            'wizard_flow[only][tshirt]' => '1',
        ]));

        $submissions = $this->em->getRepository(WizardSubmission::class)->findAll();
        self::assertCount(1, $submissions);
        self::assertSame(SubmissionStatus::Completed, $submissions[0]->getStatus());
        self::assertSame(0, $submissions[0]->getTotalAmountCents());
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
        $wizard = new WizardForm('priced');
        $wizard->setTitle('Priced');
        $this->em->persist(new FormPaymentSettings($wizard, new PaymentSettings(paymentMode: PaymentMode::Required)));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableAdminMails(true));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableCustomerMails(true));
        $step = new WizardStep('only');
        $step->setTitle('Only');
        $wizard->addStep($step);

        $position = 0;
        foreach ([
            'name' => ['text', []],
            'tshirt' => [
                'checkbox_with_price', [
                    'price' => '12.50',
                ]],
        ] as $name => [$type, $config]) {
            $field = new WizardField($name . '-field');
            $field->setName($name);
            $field->setLabel(ucfirst($name));
            $field->setType($type);
            $field->setConfig($config);
            $link = new WizardStepField($step, $field);
            $link->setPosition($position++);
            $step->addStepField($link);
            $this->em->persist($field);
        }

        $this->em->persist($wizard);
        $this->em->flush();
    }
}
