<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Form;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * The builder moves fields between steps with their uuid (FW-905): the stored field moves along instead of being
 * deleted and created again.
 */
final class FieldMoveFunctionalTest extends FunctionalTestCase
{
    private const string FIRST = '0192e7a0-0000-7000-8000-00000000f001';

    private const string SECOND = '0192e7a0-0000-7000-8000-00000000f002';

    private const string NEW_STEP = '0192e7a0-0000-7000-8000-00000000f003';

    private const string NAME_FIELD = '0192e7a0-0000-7000-8000-00000000f101';

    private const string EMAIL_FIELD = '0192e7a0-0000-7000-8000-00000000f102';

    private const string NOTE_FIELD = '0192e7a0-0000-7000-8000-00000000f103';

    public function testAFieldMovesToAnExistingStepWithItsUuidAndConfig(): void
    {
        $id = $this->create();
        $fieldBefore = $this->stepField(self::EMAIL_FIELD)->getField()->getUuid();

        $this->update($id, [
            $this->step(self::FIRST, 'One', [$this->field(self::NAME_FIELD, 'name')]),
            $this->step(self::SECOND, 'Two', [$this->field(self::NOTE_FIELD, 'note'), $this->field(self::EMAIL_FIELD, 'email')]),
        ]);

        self::assertSame([
            self::FIRST => ['name'],
            self::SECOND => ['note', 'email'],
        ], $this->structure());
        $moved = $this->stepField(self::EMAIL_FIELD);
        self::assertSame($fieldBefore, $moved->getField()->getUuid());
        self::assertSame([
            'placeholder' => 'you@example.com',
        ], $moved->getField()->getConfig());
    }

    public function testAFieldMovesToANewStep(): void
    {
        $id = $this->create();

        $this->update($id, [
            $this->step(self::FIRST, 'One', [$this->field(self::NAME_FIELD, 'name')]),
            $this->step(self::NEW_STEP, 'New', [$this->field(self::EMAIL_FIELD, 'email')]),
            $this->step(self::SECOND, 'Two', [$this->field(self::NOTE_FIELD, 'note')]),
        ]);

        self::assertSame([
            self::FIRST => ['name'],
            self::NEW_STEP => ['email'],
            self::SECOND => ['note'],
        ], $this->structure());
    }

    public function testAFieldSurvivesWhenItsOldStepIsDeleted(): void
    {
        $id = $this->create();

        $this->update($id, [
            $this->step(self::SECOND, 'Two', [$this->field(self::NAME_FIELD, 'name'), $this->field(self::NOTE_FIELD, 'note')]),
        ]);

        self::assertSame([
            self::SECOND => ['name', 'note'],
        ], $this->structure());
        self::assertCount(2, $this->em->getRepository(WizardStepField::class)->findAll());
    }

    public function testARemovedFieldIsDeleted(): void
    {
        $id = $this->create();

        $this->update($id, [
            $this->step(self::FIRST, 'One', [$this->field(self::NAME_FIELD, 'name')]),
            $this->step(self::SECOND, 'Two', [$this->field(self::NOTE_FIELD, 'note')]),
        ]);

        self::assertSame([
            self::FIRST => ['name'],
            self::SECOND => ['note'],
        ], $this->structure());
        self::assertNull($this->em->getRepository(WizardStepField::class)->find(self::EMAIL_FIELD));
    }

    private function create(): string
    {
        $this->client->disableReboot();
        $this->request('POST', '/admin/api/fw/forms', [
            'title' => 'Moving',
            'steps' => [
                $this->step(self::FIRST, 'One', [$this->field(self::NAME_FIELD, 'name'), $this->field(self::EMAIL_FIELD, 'email')]),
                $this->step(self::SECOND, 'Two', [$this->field(self::NOTE_FIELD, 'note')]),
            ],
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertIsString($data['id']);

        return $data['id'];
    }

    /**
     * @param list<array<string, mixed>> $steps
     */
    private function update(string $id, array $steps): void
    {
        $this->request('PUT', '/admin/api/fw/forms/' . $id, [
            'title' => 'Moving',
            'steps' => $steps,
        ]);
        self::assertResponseIsSuccessful();
    }

    /**
     * @param list<array<string, mixed>> $fields
     * @return array<string, mixed>
     */
    private function step(string $id, string $title, array $fields): array
    {
        return [
            'id' => $id,
            'type' => 'step',
            'title' => $title,
            'fields' => $fields,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function field(string $id, string $name): array
    {
        $field = [
            'id' => $id,
            'type' => $name === 'email' ? 'email' : 'text',
            'name' => $name,
            'label' => ucfirst($name),
        ];

        return $name === 'email' ? [
            ...$field,
            'placeholder' => 'you@example.com',
        ] : $field;
    }

    /**
     * @return array<string, list<string>>
     */
    private function structure(): array
    {
        $this->em->clear();
        $form = $this->em->getRepository(WizardForm::class)->findAll()[0];
        $steps = iterator_to_array($form->getSteps(), false);
        usort($steps, static fn (WizardStep $a, WizardStep $b): int => $a->getPosition() <=> $b->getPosition());

        $structure = [];
        foreach ($steps as $step) {
            $structure[$step->getUuid()] = array_map(
                static fn (WizardStepField $stepField): string => $stepField->getField()->getName(),
                $step->getStepFields(),
            );
        }

        return $structure;
    }

    private function stepField(string $uuid): WizardStepField
    {
        $this->em->clear();
        $stepField = $this->em->getRepository(WizardStepField::class)->find($uuid);
        self::assertInstanceOf(WizardStepField::class, $stepField);

        return $stepField;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function request(string $method, string $uri, array $payload): void
    {
        $this->client->request($method, $uri, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode($payload, \JSON_THROW_ON_ERROR));
    }
}
