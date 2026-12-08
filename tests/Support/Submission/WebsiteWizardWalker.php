<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Submission;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Fills in a form on the website the way a visitor does: step by step, with the answers of a round-trip fixture
 * (keyed by step uuid and field name), until the wizard redirects after finishing.
 */
final readonly class WebsiteWizardWalker
{
    private const int MAX_STEPS = 50;

    /**
     * @param bool $renderedFieldsOnly skip answers for fields the form does not show, for a form saved by an older
     *                                 release than the fixture
     */
    public function __construct(
        private KernelBrowser $client,
        private bool $renderedFieldsOnly = false,
    ) {
    }

    /**
     * @param array<string, array<string, mixed>> $answers
     * @return string the redirect target after finishing
     */
    public function complete(string $formId, array $answers): string
    {
        $this->client->getCookieJar()->clear();
        $crawler = $this->client->request('GET', '/_wizard/' . $formId);

        for ($i = 0; $i < self::MAX_STEPS; ++$i) {
            $response = $this->client->getResponse();
            if ($response->isRedirection()) {
                return (string) $response->headers->get('Location');
            }
            if ($response->getStatusCode() !== 200) {
                throw new \RuntimeException(\sprintf('Form %s answered %d: %s', $formId, $response->getStatusCode(), $this->errors($crawler)));
            }

            $button = $crawler->filter('button[name$="[next]"]');
            if ($button->count() === 0) {
                $button = $crawler->filter('button[name$="[finish]"]');
            }
            if ($button->count() === 0) {
                throw new \RuntimeException(\sprintf('Form %s shows no next or finish button.', $formId));
            }

            $form = $button->form();
            $values = $form->getPhpValues();
            $rendered = \is_array($values['wizard_flow'] ?? null) ? $values['wizard_flow'] : [];
            $answered = array_intersect_key($this->stepValues($answers, $this->yesNoFields($crawler)), $rendered);
            if ($this->renderedFieldsOnly) {
                $answered = $this->onlyRenderedFields($answered, $crawler);
            }
            $values['wizard_flow'] = array_replace_recursive($rendered, $answered);
            $crawler = $this->client->request('POST', $form->getUri(), $values);
        }

        throw new \RuntimeException(\sprintf('Form %s did not finish within %d steps.', $formId, self::MAX_STEPS));
    }

    /**
     * @param array<string, array<string, mixed>> $answers
     * @param list<string> $yesNoFields
     * @return array<string, array<string, mixed>>
     */
    private function stepValues(array $answers, array $yesNoFields): array
    {
        $values = [];
        foreach ($answers as $step => $fields) {
            foreach ($fields as $name => $value) {
                if (\in_array(\sprintf('wizard_flow[%s][%s]', $step, $name), $yesNoFields, true) && \is_string($value)) {
                    $value = $value === 'yes';
                    $values[$step][$name] = $value ? '1' : '0';

                    continue;
                }
                $converted = $this->value($value);
                if ($converted !== null) {
                    $values[$step][$name] = $converted;
                }
            }
        }

        return $values;
    }

    /**
     * Read from the page, not from the form values: an unchecked checkbox is a field without a value.
     *
     * @param array<string, array<string, mixed>> $values
     * @return array<string, array<string, mixed>>
     */
    private function onlyRenderedFields(array $values, Crawler $crawler): array
    {
        $fields = [];
        $crawler->filter('[name^="wizard_flow["]')->each(static function (Crawler $node) use (&$fields): void {
            if (preg_match('/^wizard_flow\[([^\]]+)\]\[([^\]]+)\]/', (string) $node->attr('name'), $match) === 1) {
                $fields[$match[1]][$match[2]] = true;
            }
        });

        foreach ($values as $step => $stepValues) {
            $values[$step] = array_intersect_key($stepValues, $fields[$step] ?? []);
        }

        return $values;
    }

    /**
     * A yes/no question is stored as "yes" or "no" but rendered as a radio pair with the values 1 and 0.
     *
     * @return list<string>
     */
    private function yesNoFields(Crawler $crawler): array
    {
        $values = [];
        $crawler->filter('input[type="radio"]')->each(static function (Crawler $radio) use (&$values): void {
            $values[(string) $radio->attr('name')][] = (string) $radio->attr('value');
        });

        return array_keys(array_filter($values, static fn (array $options): bool => array_diff($options, ['', '0', '1']) === [] && \in_array('0', $options, true)));
    }

    private function value(mixed $value): mixed
    {
        return match (true) {
            $value === true => '1',
            $value === false, $value === null => null,
            \is_array($value) => array_filter(array_map($this->value(...), $value), static fn (mixed $item): bool => $item !== null),
            \is_scalar($value) => (string) $value,
            default => null,
        };
    }

    private function errors(Crawler $crawler): string
    {
        return implode(' | ', $crawler->filter('.form-error-message, .yw-error, [id$="_errors"], .invalid-feedback, ul li')->each(
            static fn (Crawler $node): string => trim($node->text()),
        ));
    }
}
