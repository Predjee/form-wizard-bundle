<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Form;

use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Domain\Condition\ConditionFieldReference;
use Yiggle\Hive\Form\Domain\Condition\ConditionOperator;
use Yiggle\Hive\Form\Domain\Condition\ConditionRule;
use Yiggle\Hive\Form\Domain\Condition\ConditionSet;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class ConditionPersistenceFunctionalTest extends FunctionalTestCase
{
    public function testStepAndFieldConditionsSurviveDoctrineHydrationAndCanBeCleared(): void
    {
        $wizard = new Form('wizard');
        $wizard->setTitle('Conditions');
        $first = new Step('first');
        $wizard->addStep($first);
        $source = new Field('source');
        $source->setName('source');
        $source->setType('text');
        $first->addStepField(new StepField($first, $source, 'source-link'));
        $second = new Step('second');
        $second->setPosition(1);
        $wizard->addStep($second);
        $field = new Field('target');
        $field->setName('target');
        $field->setType('text');
        $link = new StepField($second, $field, 'target-link');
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
        $loaded = $this->em->find(Form::class, 'wizard');
        self::assertNotNull($loaded);
        $loadedStep = $this->em->find(Step::class, 'second');
        $loadedLink = $this->em->find(StepField::class, 'target-link');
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
