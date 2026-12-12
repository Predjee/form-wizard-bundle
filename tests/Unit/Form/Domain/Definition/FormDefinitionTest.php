<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Form\Domain\Definition;

use PHPUnit\Framework\TestCase;
use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;

final class FormDefinitionTest extends TestCase
{
    public function testItRoundTripsAndKeepsItsHash(): void
    {
        $definition = FormDefinition::of($this->form('First name'));
        $restored = FormDefinition::fromArray(json_decode(json_encode($definition->toArray(), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR));

        self::assertEquals($definition, $restored);
        self::assertSame($definition->hash(), $restored->hash());
        self::assertSame('First name', $restored->fields()[0]->label);
    }

    public function testTheHashFollowsTheQuestions(): void
    {
        self::assertSame(FormDefinition::of($this->form('First name'))->hash(), FormDefinition::of($this->form('First name'))->hash());
        self::assertNotSame(FormDefinition::of($this->form('First name'))->hash(), FormDefinition::of($this->form('Given name'))->hash());
    }

    public function testAsFormShowsTheAnsweredQuestionsWithTheLiveSettings(): void
    {
        $answered = FormDefinition::of($this->form('First name'));
        $live = $this->form('Given name');
        $live->rename('Renamed form');

        $form = $answered->asForm($live);

        self::assertSame('Renamed form', $form->getTitle());
        self::assertSame('First name', $form->getOrderedSteps()[0]->getStepFields()[0]->getField()->getLabel());
        self::assertSame('form', $form->getUuid());
    }

    private function form(string $label): Form
    {
        $form = new Form('form');
        $form->rename('Registration');
        $step = new Step('step');
        $step->retitle('You');
        $field = new Field();
        $field->rename('first_name')->relabel($label)->changeType('text')->configure([
            'placeholder' => 'Ann',
        ]);
        $step->addStepField(new StepField($step, $field, 'step-field'));
        $form->addStep($step);

        return $form;
    }
}
