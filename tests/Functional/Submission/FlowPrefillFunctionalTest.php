<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\UserInterface\Flow\FlowPrefill;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class FlowPrefillFunctionalTest extends FunctionalTestCase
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

        $submissions = $this->em->getRepository(Submission::class)->findAll();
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
        $wizard = new Form('prefill');
        $wizard->setTitle('Prefill wizard');
        $step = new Step('order');
        $step->setTitle('Order');
        $wizard->addStep($step);

        $this->addField($step, 'package', 'choice_with_price', [
            FlowPrefill::PARAM => 'package',
            FlowPrefill::LOCKED => true,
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
            FlowPrefill::PARAM => 'utm',
            'value' => 'direct',
        ]);

        $this->em->persist($wizard);
        $this->em->flush();
    }

    /**
     * @param array<string, mixed> $config
     */
    private function addField(Step $step, string $name, string $type, array $config): void
    {
        $field = new Field($name);
        $field->setName($name);
        $field->setLabel(ucfirst($name));
        $field->setType($type);
        $field->setConfig($config);
        $step->addStepField(new StepField($step, $field, 'order-' . $name));
        $this->em->persist($field);
    }
}
