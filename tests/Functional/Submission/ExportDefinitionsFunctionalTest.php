<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\FormDefinitionRecord;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class ExportDefinitionsFunctionalTest extends FunctionalTestCase
{
    public function testEachSubmissionIsExportedAgainstTheQuestionsItWasAnswered(): void
    {
        $form = new Form('changing-form');
        $form->rename('Changing form');
        $step = new Step('changing-step');
        $step->retitle('Details');
        $form->addStep($step);
        $name = $this->addField($step, 'name', 'Name', 0);
        $removed = $this->addField($step, 'diet', 'Diet', 1);
        $this->em->persist($form);
        $this->em->flush();

        $this->answer($form, 'sub-before', new \DateTimeImmutable('2026-01-01'), [
            'name' => 'Anna',
            'diet' => 'Vegan',
        ]);

        $name->getField()->relabel('Full name');
        $step->removeStepField($removed);
        $this->em->remove($removed);
        $this->em->remove($removed->getField());
        $this->addField($step, 'size', 'Shirt size', 2);
        $this->em->flush();

        $this->answer($form, 'sub-after', new \DateTimeImmutable('2026-02-01'), [
            'name' => 'Bob',
            'size' => 'L',
        ]);

        $this->client->request('GET', '/admin/api/hive/forms/changing-form/submissions.csv');

        self::assertResponseIsSuccessful();
        $lines = array_values(array_filter(explode("\n", ltrim($this->client->getInternalResponse()->getContent(), "\xEF\xBB\xBF"))));
        $headers = array_map(strval(...), str_getcsv($lines[0], ';', escape: ''));
        self::assertSame(['Full name', 'Shirt size', 'Diet'], \array_slice($headers, -3), 'A renamed question is one column under its newest label; a removed one comes last.');

        $rows = [];
        foreach (\array_slice($lines, 1) as $line) {
            $row = array_combine($headers, str_getcsv($line, ';', escape: ''));
            $rows[(string) $row['Full name']] = $row;
        }
        self::assertSame([
            'Full name' => 'Anna',
            'Shirt size' => '',
            'Diet' => 'Vegan',
        ], array_intersect_key($rows['Anna'], array_flip(['Full name', 'Shirt size', 'Diet'])));
        self::assertSame([
            'Full name' => 'Bob',
            'Shirt size' => 'L',
            'Diet' => '',
        ], array_intersect_key($rows['Bob'], array_flip(['Full name', 'Shirt size', 'Diet'])));
    }

    private function addField(Step $step, string $name, string $label, int $position): StepField
    {
        $field = new Field();
        $field->rename($name)->relabel($label)->changeType('text');
        $stepField = new StepField($step, $field, 'changing-' . $name);
        $stepField->placeAt($position);
        $step->addStepField($stepField);
        $this->em->persist($field);
        $this->em->persist($stepField);

        return $stepField;
    }

    /**
     * @param array<string, string> $answers
     */
    private function answer(Form $form, string $uuid, \DateTimeImmutable $at, array $answers): void
    {
        $definition = new FormDefinitionRecord(FormDefinition::of($form), $at);
        $submission = new Submission($form, $uuid);
        $submission->answeredAgainst($definition);
        $submission->recordAnswers([
            'changing-step' => $answers,
        ], SearchText::none(), AnswerKeys::none());
        $this->em->persist($definition);
        $this->em->persist($submission);
        $this->em->flush();
    }
}
