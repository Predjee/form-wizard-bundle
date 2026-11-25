<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Form;

use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionOperator;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionRule;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionSet;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

final class ConditionPersistenceFunctionalTest extends FunctionalTestCase
{
    public function testStepAndFieldConditionsSurviveDoctrineHydrationAndCanBeCleared(): void
    {
        $wizard = new WizardForm('wizard');
        $wizard->setTitle('Conditions');
        $first = new WizardStep('first');
        $wizard->addStep($first);
        $source = new WizardField('source');
        $source->setName('source');
        $source->setType('text');
        $first->addStepField(new WizardStepField($first, $source, 'source-link'));
        $second = new WizardStep('second');
        $second->setPosition(1);
        $wizard->addStep($second);
        $field = new WizardField('target');
        $field->setName('target');
        $field->setType('text');
        $link = new WizardStepField($second, $field, 'target-link');
        $second->addStepField($link);
        self::assertNull($second->getConditions());
        self::assertNull($link->getConditions());
        $conditions = new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference('first', 'source'), ConditionOperator::Is, 'yes')]);
        $second->setConditions($conditions);
        $link->setConditions($conditions);
        $this->em->persist($source);
        $this->em->persist($field);
        $this->em->persist($wizard);
        $this->em->flush();
        $this->em->clear();
        $loaded = $this->em->find(WizardForm::class, 'wizard');
        self::assertNotNull($loaded);
        $loadedStep = $this->em->find(WizardStep::class, 'second');
        $loadedLink = $this->em->find(WizardStepField::class, 'target-link');
        self::assertNotNull($loadedStep);
        self::assertNotNull($loadedLink);
        self::assertEquals($conditions, $loadedStep->getConditions());
        self::assertEquals($conditions, $loadedLink->getConditions());
        self::assertTrue(new ConditionEvaluator()->visibleFields($loaded, [
            'first' => [
                'source' => 'yes',
            ],
        ])->isVisible('second', 'target'));
        self::assertFalse(new ConditionEvaluator()->visibleFields($loaded, [
            'first' => [
                'source' => 'no',
            ],
        ])->isVisible('second', 'target'));
        $loadedStep->setConditions(null);
        $loadedLink->setConditions(null);
        $this->em->flush();
        $this->em->refresh($loadedStep);
        $this->em->refresh($loadedLink);
        self::assertNull($loadedStep->getConditions());
        self::assertNull($loadedLink->getConditions());
    }
}
