<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentCompletionGate;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\FormPaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\PaymentLookup;

/**
 * Counterpart of CommerceDisabledFunctionalTest: with commerce enabled the same priced form is held until paid.
 */
final class CommercePaidFlowFunctionalTest extends FunctionalTestCase
{
    use PaymentLookup;

    public function testPricedFormIsPaidThroughTheFakeProviderAndCompletes(): void
    {
        self::assertInstanceOf(PaymentCompletionGate::class, self::getContainer()->get(CompletionGateInterface::class));
        $this->paidWizard();

        $crawler = $this->client->request('GET', '/_wizard/priced');
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'wizard_flow[only][name]' => 'Ann',
            'wizard_flow[only][tshirt]' => '1',
        ]));

        $submission = $this->onlySubmission();
        self::assertSame(SubmissionStatus::AwaitingPayment, $submission->getStatus());
        self::assertSame(1250, $submission->getTotalAmountCents());
        self::assertSame(PaymentStatus::Open, $this->payments()->latestOf($submission)?->getStatus());

        $checkoutUrl = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringContainsString('/_wizard/fake-payment/', $checkoutUrl);
        $crawler = $this->client->request('GET', $checkoutUrl);
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton('Paid')->form());
        self::assertResponseStatusCodeSame(303);

        $this->client->followRedirect();
        self::assertResponseRedirects('http://localhost/_wizard/priced');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('button[name$="[finish]"]');

        $submission = $this->onlySubmission();
        self::assertSame(SubmissionStatus::Completed, $submission->getStatus());
        self::assertSame(PaymentStatus::Completed, $this->payments()->latestOf($submission)?->getStatus());
        self::assertSame(1250, $this->payments()->latestOf($submission)->getAmountCents());
    }

    private function onlySubmission(): WizardSubmission
    {
        $this->em->clear();
        $submissions = $this->em->getRepository(WizardSubmission::class)->findAll();
        self::assertCount(1, $submissions);

        return $submissions[0];
    }

    private function paidWizard(): void
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('priced');
        $wizard->setTitle('Priced');
        $this->em->persist(new FormPaymentSettings($wizard, new PaymentSettings(paymentMode: PaymentMode::Required, paymentProvider: FakePaymentProvider::ALIAS)));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableAdminMails(true));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableCustomerMails(true));
        $step = new WizardStep('only');
        $step->setTitle('Only');
        $wizard->addStep($step);

        $position = 0;
        foreach ([
            'name' => ['text', []],
            'tshirt' => ['checkbox_with_price', [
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
