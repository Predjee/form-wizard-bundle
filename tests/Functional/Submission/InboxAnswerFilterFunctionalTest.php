<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Submission\Application\Search\ChoiceAnswers;
use Yiggle\Hive\Submission\Domain\Model\SearchText;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class InboxAnswerFilterFunctionalTest extends FunctionalTestCase
{
    private const string FORM = 'inbox-answers';

    private const string STEP = 'about';

    private const string LIST = '/admin/api/hive/forms/' . self::FORM . '/submissions';

    public function testThePanelOffersTheChoiceQuestionsWithTheirLabels(): void
    {
        $this->formWithSubmissions();

        $this->client->request('GET', '/admin/api/hive/forms/' . self::FORM . '/inbox-filters');

        self::assertResponseIsSuccessful();
        $questions = array_column($this->json()['questions'], null, 'key');
        self::assertSame(['about::ticket', 'about::lunch', 'about::participants::size'], array_keys($questions));
        self::assertSame(['Adult', 'Child'], array_column($questions['about::ticket']['options'], 'label'));
        self::assertSame(['Yes please', 'No'], array_column($questions['about::lunch']['options'], 'label'));
        self::assertSame('Participants › Size', $questions['about::participants::size']['label']);
    }

    public function testAnAnswerFilterKeepsThePeopleWhoChoseIt(): void
    {
        $this->formWithSubmissions();

        self::assertSame(['cas', 'anna'], $this->idsFor([
            'about::ticket' => ['adult'],
        ]));
        self::assertSame(['cas', 'bob', 'anna'], $this->idsFor([
            'about::ticket' => ['adult', 'child'],
        ]), 'Options of one question are alternatives.');
        self::assertSame(['anna'], $this->idsFor([
            'about::ticket' => ['adult'],
            'about::lunch' => ['1'],
        ]), 'Every question must match.');
        self::assertSame(['cas', 'anna'], $this->idsFor([
            'about::participants::size' => ['m'],
        ]), 'A row of a group counts.');
    }

    public function testTheViewCountsFollowTheFilters(): void
    {
        $this->formWithSubmissions();

        $this->client->request('GET', self::LIST, [
            'chip' => 'all',
            'filter' => [
                'answers' => [
                    'about::lunch' => ['0'],
                ],
            ],
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame(2, array_column($this->json()['counts'], 'count', 'key')['all']);
        self::assertSame(2, $this->json()['total']);
    }

    public function testAQuestionOrOptionOutsideTheFormIsRefused(): void
    {
        $this->formWithSubmissions();

        $this->client->request('GET', self::LIST, [
            'filter' => [
                'answers' => [
                    'about::email' => ['anna@example.test'],
                ],
            ],
        ]);
        self::assertResponseStatusCodeSame(400);

        $this->client->request('GET', self::LIST, [
            'filter' => [
                'answers' => [
                    'about::ticket' => ['vip'],
                ],
            ],
        ]);
        self::assertResponseStatusCodeSame(400);
        $this->expectLoggedErrors('/BadRequestHttpException: "Unknown question/', '/BadRequestHttpException: "Unknown option/');
    }

    /**
     * @param array<string, list<string>> $answers
     *
     * @return list<string>
     */
    private function idsFor(array $answers): array
    {
        $this->client->request('GET', self::LIST, [
            'filter' => [
                'answers' => $answers,
            ],
        ]);
        self::assertResponseIsSuccessful();

        return array_column($this->json()['_embedded']['hive_submissions'], 'id');
    }

    private function formWithSubmissions(): void
    {
        $this->client->disableReboot();

        $form = new Form(self::FORM);
        $form->rename('Inbox answers');
        $step = new Step(self::STEP);
        $step->retitle('About you');
        $form->addStep($step);

        foreach ([
            'email' => ['email', 'Email', []],
            'ticket' => ['choice_with_price', 'Ticket', [
                'options' => [[
                    'label' => 'Adult',
                    'value' => 'adult',
                ], [
                    'label' => 'Child',
                    'value' => 'child',
                ]],
            ]],
            'lunch' => ['radio_with_price', 'Lunch', [
                'yesLabel' => 'Yes please',
            ]],
            'participants' => ['repeatable_group', 'Participants', [
                'rowFields' => [[
                    'type' => 'choice_with_price',
                    'name' => 'size',
                    'label' => 'Size',
                    'options' => [[
                        'label' => 'Medium',
                        'value' => 'm',
                    ], [
                        'label' => 'Large',
                        'value' => 'l',
                    ]],
                ]],
            ]],
        ] as $name => [$type, $label, $config]) {
            $field = new Field(self::FORM . '-' . $name);
            $field->rename($name);
            $field->relabel($label);
            $field->changeType($type);
            $field->configure($config);
            $step->addStepField(new StepField($step, $field, self::FORM . '-' . $name . '-sf'));
            $this->em->persist($field);
        }
        $this->em->persist($form);

        $this->submission($form, 'anna', 'adult', true, ['m'], '-3 hours');
        $this->submission($form, 'bob', 'child', false, ['l'], '-2 hours');
        $this->submission($form, 'cas', 'adult', '0', ['l', 'm'], '-1 hour');
        $this->em->flush();
    }

    /**
     * @param list<string> $sizes
     */
    private function submission(Form $form, string $uuid, string $ticket, bool|string $lunch, array $sizes, string $created): void
    {
        $submission = new Submission($form, $uuid);
        $data = [
            self::STEP => [
                'email' => $uuid . '@example.test',
                'ticket' => $ticket,
                'lunch' => $lunch,
                'participants' => array_map(static fn (string $size): array => [
                    'size' => $size,
                ], $sizes),
            ],
        ];
        $choices = self::getContainer()->get(ChoiceAnswers::class);
        self::assertInstanceOf(ChoiceAnswers::class, $choices);
        $submission->recordAnswers($data, SearchText::none(), $choices->keysOf($submission->getDefinition(), $data));
        new \ReflectionProperty(Submission::class, 'createdAt')->setValue($submission, new \DateTimeImmutable($created));
        $this->em->persist($submission);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        /** @var array<string, mixed> $data */
        return $data;
    }
}
