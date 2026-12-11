<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Submission;

use Doctrine\ORM\EntityManagerInterface;
use Yiggle\Hive\Form\Domain\FieldType\CoreFieldType;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Submission\Application\Search\AnswerSearchText;
use Yiggle\Hive\Submission\Domain\Model\AnswerKeys;
use Yiggle\Hive\Submission\Domain\Model\Submission;

/**
 * A form with a name, an option list and a repeatable group, and the people who answered it, for inbox search tests.
 */
final class SearchableInbox
{
    public const string FORM = 'search-form';

    private const string STEP = 'step-contact-7f3a';

    /**
     * @return iterable<string, array{string, int}> what an editor types, and how many people it finds
     */
    public static function searches(): iterable
    {
        yield 'same case' => ['Jansen', 1];
        yield 'lower case' => ['jansen', 1];
        yield 'upper case' => ['JANSEN', 1];
        yield 'letter with diaeresis' => ['daniëlle', 1];
        yield 'letter with diaeresis, upper case' => ['DANIËLLE', 1];
        yield 'first and last name stored apart' => ['Anna de Vries', 1];
        yield 'words in another order' => ['vries anna', 1];
        yield 'option label as shown' => ['10 km', 1];
        yield 'answer in a row of a group' => ['Byron', 1];
        yield 'option label in a row of a group' => ['large', 1];
        yield 'option value nobody sees' => ['10km', 0];
        yield 'question name nobody sees' => ['firstname', 0];
        yield 'step id nobody sees' => ['7f3a', 0];
        yield 'old answer of an anonymised person' => ['Erased', 0];
    }

    public static function create(EntityManagerInterface $em, AnswerSearchText $searchText): void
    {
        $form = new Form(self::FORM);
        $form->rename('Search');
        $step = new Step(self::STEP);
        foreach ([
            'firstname' => [CoreFieldType::TEXT, []],
            'lastname' => [CoreFieldType::TEXT, []],
            'distance' => [CoreFieldType::CHOICE_WITH_PRICE, [
                'options' => [[
                    'label' => '10 km',
                    'value' => '10km',
                ], [
                    'label' => '5 km',
                    'value' => '5km',
                ]],
            ]],
            'walkers' => [CoreFieldType::REPEATABLE_GROUP, [
                'rowFields' => [[
                    'name' => 'walker',
                    'type' => CoreFieldType::TEXT,
                    'label' => 'Walker',
                ], [
                    'name' => 'size',
                    'type' => CoreFieldType::CHOICE_WITH_PRICE,
                    'label' => 'Size',
                    'options' => [[
                        'label' => 'Large',
                        'value' => 'l',
                    ]],
                ]],
            ]],
        ] as $name => [$type, $config]) {
            $field = new Field(self::FORM . '-' . $name);
            $field->rename($name);
            $field->changeType($type);
            $field->configure($config);
            $step->addStepField(new StepField($step, $field));
        }
        $form->addStep($step);
        $em->persist($form);

        foreach ([
            'danielle' => [
                'firstname' => 'Daniëlle',
                'lastname' => 'Jansen',
                'distance' => '10km',
            ],
            'anna' => [
                'firstname' => 'Anna',
                'lastname' => 'de Vries',
                'distance' => '5km',
                'walkers' => [[
                    'walker' => 'Byron',
                    'size' => 'l',
                ]],
            ],
            'piet' => [
                'firstname' => 'Piet',
                'lastname' => 'Vries',
            ],
            'erased' => [
                'firstname' => 'Erased',
                'lastname' => 'Person',
            ],
        ] as $uuid => $answers) {
            $submission = new Submission($form, $uuid);
            $data = [
                self::STEP => $answers,
            ];
            $submission->recordAnswers($data, $searchText->of($submission->getDefinition(), $data), AnswerKeys::none());
            if ($uuid === 'erased') {
                $submission->anonymize();
            }
            $em->persist($submission);
        }
        $em->flush();
    }
}
