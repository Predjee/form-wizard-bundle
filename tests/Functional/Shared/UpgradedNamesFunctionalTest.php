<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Shared;

use Yiggle\Hive\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\Hive\Form\Domain\Model\WizardField;
use Yiggle\Hive\Form\Domain\Model\WizardForm;
use Yiggle\Hive\Form\Domain\Model\WizardStep;
use Yiggle\Hive\Form\Domain\Model\WizardStepField;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmission;
use Yiggle\Hive\Tests\Fixtures\Extension\Upgraded\UpgradedNamedFieldTypeHandler;
use Yiggle\Hive\Tests\Fixtures\Extension\Upgraded\UpgradedNamedPaymentProvider;
use Yiggle\Hive\Tests\Fixtures\Extension\Upgraded\UpgradedNamedSubmissionListener;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Kernel\UpgradedNamesTestKernel;
use Yiggle\Hive\Tests\Support\Submission\WebsiteWizardWalker;
use Yiggle\Hive\YiggleHiveBundle;

/**
 * FW-997a: a host written against the names from before the rename to Yiggle Hive boots and takes a submission.
 */
final class UpgradedNamesFunctionalTest extends FunctionalTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
    }

    public function testTheOldBundleClassIsTheRenamedBundle(): void
    {
        self::assertInstanceOf(YiggleHiveBundle::class, self::$kernel?->getBundle('YiggleHiveBundle'));
    }

    public function testAPaymentProviderWithTheOldAttributeIsRegistered(): void
    {
        $providers = self::getContainer()->get(PaymentProviderRegistryInterface::class);
        self::assertInstanceOf(PaymentProviderRegistryInterface::class, $providers);
        self::assertInstanceOf(UpgradedNamedPaymentProvider::class, $providers->get(UpgradedNamedPaymentProvider::ALIAS));
    }

    public function testASubmissionRunsThroughTheOldFieldTypeAndReachesTheOldEventListener(): void
    {
        $this->persistForm();

        new WebsiteWizardWalker($this->client)->complete('upgraded-form', [
            'step' => [
                'nickname' => 'Bee',
            ],
        ]);

        $submissions = $this->em->getRepository(WizardSubmission::class)->findAll();
        self::assertCount(1, $submissions);
        self::assertSame('Bee', $submissions[0]->getData()['step']['nickname'] ?? null);

        $listener = self::getContainer()->get(UpgradedNamedSubmissionListener::class);
        self::assertInstanceOf(UpgradedNamedSubmissionListener::class, $listener);
        self::assertSame(['Workshop'], $listener->formTitles);
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return UpgradedNamesTestKernel::class;
    }

    private function persistForm(): void
    {
        $form = new WizardForm('upgraded-form');
        $form->setTitle('Workshop');
        $step = new WizardStep('step');
        $step->setTitle('About you');
        $form->addStep($step);
        $field = new WizardField('nickname');
        $field->setName('nickname');
        $field->setLabel('Nickname');
        $field->setType(UpgradedNamedFieldTypeHandler::KEY);
        $step->addStepField(new WizardStepField($step, $field, 'nickname-field'));
        $this->em->persist($form);
        $this->em->flush();
    }
}
