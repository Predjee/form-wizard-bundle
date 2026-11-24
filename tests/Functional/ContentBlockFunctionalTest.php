<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional;

use Yiggle\FormWizardBundle\Application\Export\SubmissionCsvExporter;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Domain\Entity\WizardField;
use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStep;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStepField;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionRule;
use Yiggle\FormWizardBundle\Domain\Model\Condition\ConditionSet;

final class ContentBlockFunctionalTest extends FunctionalTestCase
{
    public function testBlockIsShownSanitizedAndLeavesNoData(): void
    {
        $wizard = $this->wizard();

        $crawler = $this->client->request('GET', '/_wizard/content');
        $block = $crawler->filter('.yw-content-block');

        self::assertCount(1, $block);
        self::assertSame('Please read this', trim($block->filter('.yw-content-block-text strong')->text()));
        self::assertCount(0, $block->filter('script'));
        self::assertCount(0, $block->filter('input'));
        self::assertSame('Terms', trim($block->filter('.yw-content-block-title')->text()));

        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'wizard_flow[only][name]' => 'Ann',
        ]));

        $submission = $this->em->getRepository(WizardSubmission::class)->findAll()[0];
        self::assertSame([
            'only' => [
                'name' => 'Ann',
            ],
        ], $submission->getData());

        $exporter = self::getContainer()->get(SubmissionCsvExporter::class);
        self::assertInstanceOf(SubmissionCsvExporter::class, $exporter);
        self::assertNotContains('Terms', $exporter->buildHeaders($wizard));
    }

    public function testBlockCanBeConditional(): void
    {
        $this->wizard(new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference('only', 'name'), ConditionOperator::IsFilled)]));

        $crawler = $this->client->request('GET', '/_wizard/content');
        $block = $crawler->filter('.yw-content-block');

        self::assertSame('hidden', $block->attr('hidden'));
        self::assertNotNull($block->attr('data-yw-condition'));
    }

    private function wizard(?ConditionSet $blockRule = null): WizardForm
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('content');
        $wizard->setTitle('Content');
        $wizard->setPaymentSettings($wizard->getPaymentSettings()->withPaymentMode(PaymentMode::None));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableAdminMails(true));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableCustomerMails(true));
        $step = new WizardStep('only');
        $step->setTitle('Only');
        $wizard->addStep($step);

        $name = new WizardField('name-field');
        $name->setName('name');
        $name->setLabel('Name');
        $name->setType('text');
        $nameLink = new WizardStepField($step, $name);
        $nameLink->setPosition(0);
        $step->addStepField($nameLink);

        $block = new WizardField('terms-field');
        $block->setName('terms');
        $block->setLabel('Terms');
        $block->setType('content_block');
        $block->setConfig([
            'content' => '<p><strong>Please read this</strong></p><script>alert(1)</script>',
            'showLabel' => true,
        ]);
        $blockLink = new WizardStepField($step, $block);
        $blockLink->setPosition(1);
        $blockLink->setRequired(true);
        $blockLink->setConditions($blockRule);
        $step->addStepField($blockLink);

        $this->em->persist($name);
        $this->em->persist($block);
        $this->em->persist($wizard);
        $this->em->flush();

        return $wizard;
    }
}
