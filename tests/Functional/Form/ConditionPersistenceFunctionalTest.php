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
        $wizard->rename('Conditions');
        $first = new Step('first');
        $wizard->addStep($first);
        $source = new Field('source');
        $source->rename('source');
        $source->changeType('text');
        $first->addStepField(new StepField($first, $source, 'source-link'));
        $second = new Step('second');
        $second->placeAt(1);
        $wizard->addStep($second);
        $field = new Field('target');
        $field->rename('target');
        $field->changeType('text');
        $link = new StepField($second, $field, 'target-link');
        $second->addStepField($link);
        self::assertNull($second->getConditions());
        self::assertNull($link->getConditions());
        $conditions = new ConditionSet(rules: [new ConditionRule(new ConditionFieldReference('first', 'source'), ConditionOperator::Is, 'yes')]);
        $second->showWhen($conditions);
        $link->showWhen($conditions);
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
        $loadedStep->showWhen(null);
        $loadedLink->showWhen(null);
        $this->em->flush();
        $this->em->refresh($loadedStep);
        $this->em->refresh($loadedLink);
        self::assertNull($loadedStep->getConditions());
        self::assertNull($loadedLink->getConditions());
    }
}
