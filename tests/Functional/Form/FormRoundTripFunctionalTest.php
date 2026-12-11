<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Submission\WebsiteFlowWalker;

/**
 * Opening a form in the admin and saving it without changes must not change the stored definition.
 * Every builder ticket keeps this green; the fixtures in tests/Fixtures/RoundTrip are shared with tests/js.
 */
final class FormRoundTripFunctionalTest extends FunctionalTestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/RoundTrip';

    private const array BASE_KEYS = ['id', 'type', 'name', 'label', 'width', 'required', 'includeInAdminMail', 'includeInCustomerMail', 'conditions'];

    /**
     * @return iterable<string, array{string}>
     */
    public static function fixtures(): iterable
    {
        foreach (glob(self::FIXTURES . '/*.json') ?: [] as $file) {
            yield basename($file, '.json') => [$file];
        }
    }

    #[DataProvider('fixtures')]
    public function testUnchangedSaveKeepsTheDefinitionAndItsResults(string $file): void
    {
        $fixture = json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($fixture);
        self::assertIsArray($fixture['form']);
        self::assertIsArray($fixture['answers']);
        /** @var list<array<string, array<string, mixed>>> $answers */
        $answers = $fixture['answers'];

        $id = $this->createForm($fixture['form']);

        $before = $this->definition();
        self::assertEquals($this->configsSent($fixture['form']), $this->configsStored($before), 'The fixture is not stored as sent.');
        $resultsBefore = $this->results($answers);

        $this->client->request('GET', '/admin/api/hive/forms/' . $id);
        self::assertResponseIsSuccessful();
        $this->request('PUT', '/admin/api/hive/forms/' . $id, (string) $this->client->getResponse()->getContent());
        self::assertResponseIsSuccessful();

        self::assertSame($before, $this->definition());
        self::assertSame($resultsBefore, $this->results($answers));
    }

    /**
     * The first answer set of every fixture is a complete, valid submission: the website accepts it.
     */
    #[DataProvider('fixtures')]
    public function testFirstAnswerSetSubmitsOnTheWebsite(string $file): void
    {
        $fixture = json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($fixture);
        self::assertIsArray($fixture['form']);
        /** @var array<string, array<string, mixed>> $answers */
        $answers = $fixture['answers'][0];

        $id = $this->createForm($fixture['form']);

        self::assertStringEndsWith('/_hive/form/' . $id, new WebsiteFlowWalker($this->client)->complete($id, $answers));
        self::assertCount(1, $this->em->getRepository(Submission::class)->findAll());
    }

    /**
     * The builder's settings panel changes only the key the editor edits; unknown config keys survive.
     */
    #[DataProvider('fixtures')]
    public function testEditingOneLabelChangesOnlyThatLabel(string $file): void
    {
        $fixture = json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($fixture);
        self::assertIsArray($fixture['form']);

        $id = $this->createForm($fixture['form']);
        $expected = $this->definition();
        self::assertIsArray($expected['steps'][0]['fields'][0] ?? null);
        $expected['steps'][0]['fields'][0]['label'] = 'Edited label';

        $this->client->request('GET', '/admin/api/hive/forms/' . $id);
        self::assertResponseIsSuccessful();
        $body = $this->json();
        self::assertIsArray($body['steps'][0]['fields'][0] ?? null);
        $body['steps'][0]['fields'][0]['label'] = 'Edited label';
        $this->request('PUT', '/admin/api/hive/forms/' . $id, $this->encode($body));
        self::assertResponseIsSuccessful();

        self::assertSame($expected, $this->definition());
    }

    /**
     * @param array<mixed> $form
     */
    private function createForm(array $form): string
    {
        $this->client->disableReboot();
        // A new form starts as a draft; the website submit needs it online.
        $this->request('POST', '/admin/api/hive/forms', $this->encode([
            ...$form,
            'status' => 'online',
        ]));
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $this->json()['id'];
        self::assertIsString($id);

        return $id;
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(): array
    {
        $form = $this->reloadForm();
        $steps = iterator_to_array($form->getSteps(), false);
        usort($steps, static fn (Step $a, Step $b): int => $a->getPosition() <=> $b->getPosition());

        return [
            'title' => $form->getTitle(),
            'steps' => array_map(fn (Step $step): array => [
                'uuid' => $step->getUuid(),
                'position' => $step->getPosition(),
                'title' => $step->getTitle(),
                'stepInstruction' => $step->getStepInstruction(),
                'conditions' => $step->getConditions()?->toArray(),
                'fields' => array_map(static fn (StepField $stepField): array => [
                    'uuid' => $stepField->getUuid(),
                    'position' => $stepField->getPosition(),
                    'width' => $stepField->getWidth(),
                    'required' => $stepField->isRequired(),
                    'includeInAdminMail' => $stepField->isIncludeInAdminMail(),
                    'includeInCustomerMail' => $stepField->isIncludeInCustomerMail(),
                    'basePrice' => $stepField->getBasePrice(),
                    'conditions' => $stepField->getConditions()?->toArray(),
                    'name' => $stepField->getField()->getName(),
                    'label' => $stepField->getField()->getLabel(),
                    'type' => $stepField->getField()->getType(),
                    'config' => $stepField->getField()->getConfig(),
                ], $this->sortedFields($step)),
            ], $steps),
        ];
    }

    /**
     * @param array<mixed> $form
     * @return array<string, mixed>
     */
    private function configsSent(array $form): array
    {
        $configs = [];
        foreach (\is_array($form['steps'] ?? null) ? $form['steps'] : [] as $step) {
            self::assertIsArray($step);
            foreach (\is_array($step['fields'] ?? null) ? $step['fields'] : [] as $field) {
                self::assertIsArray($field);
                $configs[$step['id'] . '/' . $field['name']] = array_diff_key($field, array_flip(self::BASE_KEYS));
            }
        }

        return $configs;
    }

    /**
     * @param array<string, mixed> $definition
     * @return array<string, mixed>
     */
    private function configsStored(array $definition): array
    {
        $configs = [];
        foreach (\is_array($definition['steps']) ? $definition['steps'] : [] as $step) {
            self::assertIsArray($step);
            foreach (\is_array($step['fields']) ? $step['fields'] : [] as $field) {
                self::assertIsArray($field);
                $config = $field['config'];
                // Options of an option source are read from the source, never stored.
                if (\is_array($config) && isset($config['optionSource'])) {
                    unset($config['options']);
                }

                $configs[$step['uuid'] . '/' . $field['name']] = $config;
            }
        }

        return $configs;
    }

    /**
     * @param list<array<string, array<string, mixed>>> $answerSets
     * @return list<array<string, mixed>>
     */
    private function results(array $answerSets): array
    {
        $form = $this->reloadForm();
        /** @var ConditionEvaluatorInterface $evaluator */
        $evaluator = static::getContainer()->get(ConditionEvaluatorInterface::class);
        /** @var PriceCalculatorInterface $prices */
        $prices = static::getContainer()->get(PriceCalculatorInterface::class);

        $results = [];
        foreach ($answerSets as $answers) {
            $options = [];
            $rows = [];
            foreach ($form->getSteps() as $step) {
                foreach ($step->getStepFields() as $stepField) {
                    $config = $stepField->getField()->getConfig();
                    $key = $step->getUuid() . '/' . $stepField->getField()->getName();
                    $options[$key] = $evaluator->hiddenOptionValues($config, $answers);
                    $value = $answers[$step->getUuid()][$stepField->getField()->getName()] ?? null;
                    if (\is_array($config['rowFields'] ?? null) && \is_array($value)) {
                        foreach ($value as $index => $row) {
                            $rows[$key][$index] = \is_array($row) ? $evaluator->visibleRowFields($config['rowFields'], $row, $answers) : null;
                        }
                    }
                }
            }
            ksort($options);
            ksort($rows);

            $receipt = $prices->getReceipt($form, $answers);
            $results[] = [
                'visibility' => $evaluator->visibleFields($form, $answers)->toArray(),
                'hiddenOptions' => $options,
                'visibleRowFields' => $rows,
                'totalMinor' => $receipt->getTotalMinor(),
                'lines' => json_decode($this->encode($receipt->getLines()), true),
            ];
        }

        return $results;
    }

    private function reloadForm(): FormInterface
    {
        $this->em->clear();
        $forms = $this->em->getRepository(Form::class)->findAll();
        self::assertCount(1, $forms);

        return $forms[0];
    }

    /**
     * @return list<StepField>
     */
    private function sortedFields(Step $step): array
    {
        $fields = array_values($step->getStepFields());
        usort($fields, static fn (StepField $a, StepField $b): int => $a->getPosition() <=> $b->getPosition());

        return $fields;
    }

    private function request(string $method, string $uri, string $content): void
    {
        $this->client->request($method, $uri, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: $content);
    }

    private function encode(mixed $data): string
    {
        return json_encode($data, \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }
}
