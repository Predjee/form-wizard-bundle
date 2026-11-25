<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Submission\UserInterface\Flow\WizardPrefill;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

final class WizardPrefillFunctionalTest extends FunctionalTestCase
{
    public function testLinkValuesOverrulePostedValuesAndPriceComesFromConfiguration(): void
    {
        $this->createWizard();
        $crawler = $this->client->request('GET', '/_wizard/prefill?package=gold&utm=newsletter');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('button[name$="[finish]"]')->form();
        $values = $form->getPhpValues();
        $values['wizard_flow']['order']['package'] = 'silver';
        $values['wizard_flow']['order']['utm'] = 'tampered';
        $this->client->request('POST', $form->getUri(), $values);
        self::assertResponseRedirects();

        $submissions = $this->em->getRepository(WizardSubmission::class)->findAll();
        self::assertCount(1, $submissions);
        $data = json_encode($submissions[0]->getData(), \JSON_THROW_ON_ERROR);
        self::assertStringContainsString('"package":"gold"', $data);
        self::assertStringContainsString('"utm":"newsletter"', $data);
        self::assertStringNotContainsString('tampered', $data);
        self::assertSame(2500, $submissions[0]->getTotalAmountCents());
    }

    public function testUnknownOptionInTheLinkLeavesTheFieldEmpty(): void
    {
        $this->createWizard();
        $crawler = $this->client->request('GET', '/_wizard/prefill?package=platinum');
        self::assertResponseIsSuccessful();

        self::assertGreaterThan(0, $crawler->filter('[name="wizard_flow[order][package]"]')->count());
        self::assertCount(0, $crawler->filter('[name="wizard_flow[order][package]"][checked], [name="wizard_flow[order][package]"] option[selected]'));
    }

    private function createWizard(): void
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('prefill');
        $wizard->setTitle('Prefill wizard');
        $step = new WizardStep('order');
        $step->setTitle('Order');
        $wizard->addStep($step);

        $this->addField($step, 'package', 'choice_with_price', [
            WizardPrefill::PARAM => 'package',
            WizardPrefill::LOCKED => true,
            'options' => [[
                'label' => 'Gold',
                'value' => 'gold',
                'price' => '25',
            ], [
                'label' => 'Silver',
                'value' => 'silver',
                'price' => '10',
            ]],
        ]);
        $this->addField($step, 'utm', 'hidden', [
            WizardPrefill::PARAM => 'utm',
            'value' => 'direct',
        ]);

        $this->em->persist($wizard);
        $this->em->flush();
    }

    /**
     * @param array<string, mixed> $config
     */
    private function addField(WizardStep $step, string $name, string $type, array $config): void
    {
        $field = new WizardField($name);
        $field->setName($name);
        $field->setLabel(ucfirst($name));
        $field->setType($type);
        $field->setConfig($config);
        $step->addStepField(new WizardStepField($step, $field, 'order-' . $name));
        $this->em->persist($field);
    }
}
