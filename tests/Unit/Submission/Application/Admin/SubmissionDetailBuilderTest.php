<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\Application\Admin;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\FormWizardBundle\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Condition\VisibilityMap;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\Application\Admin\NoticeTone;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionDetailBuilder;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionDetailContributorInterface;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionDetailSection;
use Yiggle\FormWizardBundle\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

final class SubmissionDetailBuilderTest extends TestCase
{
    public function testWithoutContributorsThePaneHasAnswersAndHistoryOnly(): void
    {
        self::assertSame(['answers', 'history'], $this->types([]));
    }

    public function testContributedSectionsAreOrderedByTypeAndKeepTheirOrderWithinAType(): void
    {
        $first = $this->contributor([
            SubmissionDetailSection::money([
                'status' => null,
                'lines' => [],
                'discounts' => [],
                'subtotal' => null,
                'vat' => [],
                'total' => '€0.00',
                'note' => null,
                'method' => null,
            ]),
            SubmissionDetailSection::notice(NoticeTone::Pending, 'first'),
        ]);
        $second = $this->contributor([
            SubmissionDetailSection::documents([]),
            SubmissionDetailSection::notice(NoticeTone::Problem, 'second'),
        ]);

        $sections = $this->build([$first, $second]);

        self::assertSame(['notice', 'notice', 'answers', 'money', 'documents', 'history'], array_column($sections, 'type'));
        self::assertSame(['first', 'second'], array_column(array_slice($sections, 0, 2), 'text'));
    }

    public function testAnswersSectionIsLeftOutWhenNoStepHasAnswers(): void
    {
        $submission = new WizardSubmission('empty');
        $submission->setForm(new WizardForm('empty'));

        $detail = $this->builder([])->build($submission, 'en');

        self::assertSame(['history'], array_column($detail['sections'], 'type'));
    }

    /**
     * @param list<SubmissionDetailContributorInterface> $contributors
     *
     * @return list<string>
     */
    private function types(array $contributors): array
    {
        return array_column($this->build($contributors), 'type');
    }

    /**
     * @param list<SubmissionDetailContributorInterface> $contributors
     *
     * @return list<array<string, mixed>>
     */
    private function build(array $contributors): array
    {
        $form = new WizardForm('form');
        $step = new WizardStep('contact');
        $step->setTitle('Contact');
        $form->addStep($step);
        $field = new WizardField('email-field');
        $field->setName('email');
        $field->setLabel('E-mail');
        $field->setType('email');
        $step->addStepField(new WizardStepField($step, $field));

        $submission = new WizardSubmission('submission');
        $submission->setForm($form);
        $submission->setData([
            'contact' => [
                'email' => 'person@example.test',
            ],
        ]);

        /** @var list<array<string, mixed>> $sections */
        $sections = $this->builder($contributors)->build($submission, 'en')['sections'];

        return $sections;
    }

    /**
     * @param list<SubmissionDetailContributorInterface> $contributors
     */
    private function builder(array $contributors): SubmissionDetailBuilder
    {
        $conditions = $this->createStub(ConditionEvaluatorInterface::class);
        $conditions->method('visibleFields')->willReturnCallback(
            static fn (mixed $form, array $data): VisibilityMap => new VisibilityMap([], [], $data),
        );
        $fieldTypes = $this->createStub(WizardFieldTypeRegistryInterface::class);
        $fieldTypes->method('has')->willReturn(false);

        return new SubmissionDetailBuilder(new FieldValueMapper(), $conditions, $fieldTypes, new IdentityTranslator(), $contributors);
    }

    /**
     * @param list<SubmissionDetailSection> $sections
     */
    private function contributor(array $sections): SubmissionDetailContributorInterface
    {
        return new readonly class($sections) implements SubmissionDetailContributorInterface {
            /**
             * @param list<SubmissionDetailSection> $sections
             */
            public function __construct(
                private array $sections,
            ) {
            }

            public function sections(WizardSubmissionInterface $submission, string $locale): array
            {
                return $this->sections;
            }

            public function timeline(WizardSubmissionInterface $submission): array
            {
                return [];
            }
        };
    }
}
