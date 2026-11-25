<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\UserInterface\Flow;

use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\FormWizardBundle\Form\Application\FieldType\WizardFieldTypeRegistry;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\ChoiceWithPriceFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\Handler\HiddenFieldTypeHandler;
use Yiggle\FormWizardBundle\Submission\UserInterface\Flow\WizardPrefill;

final class WizardPrefillTest extends TestCase
{
    private WizardPrefill $prefill;

    private WizardForm $wizard;

    private Session $session;

    protected function setUp(): void
    {
        $this->prefill = new WizardPrefill(new WizardFieldTypeRegistry(new ServiceLocator([
            HiddenFieldTypeHandler::KEY => static fn (): HiddenFieldTypeHandler => new HiddenFieldTypeHandler(),
            ChoiceWithPriceFieldTypeHandler::KEY => static fn (): ChoiceWithPriceFieldTypeHandler => new ChoiceWithPriceFieldTypeHandler(new IdentityTranslator()),
        ])));
        $this->session = new Session(new MockArraySessionStorage());

        $this->wizard = new WizardForm('prefill');
        $step = new WizardStep('order');
        $this->wizard->addStep($step);
        $this->addField($step, 'utm', HiddenFieldTypeHandler::KEY, [
            WizardPrefill::PARAM => 'utm',
            'value' => 'direct',
        ]);
        $this->addField($step, 'package', 'choice_with_price', [
            WizardPrefill::PARAM => ' package ',
            'options' => [[
                'label' => 'Gold',
                'value' => 'gold',
            ], [
                'label' => 'Silver',
                'value' => 'silver',
            ]],
        ]);
        $this->addField($step, 'locked', 'choice_with_price', [
            WizardPrefill::PARAM => 'locked',
            WizardPrefill::LOCKED => true,
            'options' => [[
                'label' => 'Gold',
                'value' => 'gold',
            ]],
        ]);
        $this->addField($step, 'unprefillable', 'choice_with_price', [
            'options' => [[
                'label' => 'Gold',
                'value' => 'gold',
            ]],
        ]);
    }

    public function testCaptureKeepsOnlyAcceptedLinkValues(): void
    {
        $this->prefill->capture($this->request('GET', [
            'utm' => 'newsletter',
            'package' => 'platinum',
            'locked' => 'gold',
            'unprefillable' => 'gold',
        ]), $this->wizard);

        self::assertSame([
            'order' => [
                'utm' => 'newsletter',
                'locked' => 'gold',
            ],
        ], $this->prefill->suggested($this->request('GET'), $this->wizard));
    }

    public function testCaptureIgnoresPostsRequestsWithoutQueryAndArrayParameters(): void
    {
        $this->prefill->capture($this->request('POST', [
            'utm' => 'newsletter',
        ]), $this->wizard);
        $this->prefill->capture($this->request('GET'), $this->wizard);
        $this->prefill->capture($this->request('GET', [
            'utm' => ['newsletter'],
        ]), $this->wizard);
        $this->prefill->capture(Request::create('/', 'GET', [
            'utm' => 'newsletter',
        ]), $this->wizard);

        self::assertSame([], $this->prefill->suggested($this->request('GET'), $this->wizard));
    }

    public function testLaterLinkKeepsEarlierValues(): void
    {
        $this->prefill->capture($this->request('GET', [
            'utm' => 'newsletter',
        ]), $this->wizard);
        $this->prefill->capture($this->request('GET', [
            'package' => 'silver',
        ]), $this->wizard);

        self::assertSame([
            'order' => [
                'utm' => 'newsletter',
                'package' => 'silver',
            ],
        ], $this->prefill->suggested($this->request('GET'), $this->wizard));
    }

    public function testHiddenFieldsAndLockedFieldsAreEnforced(): void
    {
        $this->prefill->capture($this->request('GET', [
            'utm' => 'newsletter',
            'package' => 'silver',
            'locked' => 'gold',
        ]), $this->wizard);

        self::assertSame([
            'order' => [
                'utm' => 'newsletter',
                'locked' => 'gold',
            ],
        ], $this->prefill->enforced($this->request('POST'), $this->wizard));
    }

    public function testHiddenFieldFallsBackToItsFixedValue(): void
    {
        self::assertSame([
            'order' => [
                'utm' => 'direct',
            ],
        ], $this->prefill->enforced($this->request('POST'), $this->wizard));
    }

    public function testForgetClearsTheLinkValues(): void
    {
        $this->prefill->capture($this->request('GET', [
            'package' => 'gold',
        ]), $this->wizard);
        $this->prefill->forget($this->request('GET'), $this->wizard);

        self::assertSame([], $this->prefill->suggested($this->request('GET'), $this->wizard));
    }

    /**
     * @param array<string, mixed> $query
     */
    private function request(string $method, array $query = []): Request
    {
        $request = Request::create('/', 'GET', $query);
        $request->setMethod($method);
        $request->setSession($this->session);

        return $request;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function addField(WizardStep $step, string $name, string $type, array $config): void
    {
        $field = new WizardField($name);
        $field->setName($name);
        $field->setType($type);
        $field->setConfig($config);
        $step->addStepField(new WizardStepField($step, $field, 'order-' . $name));
    }
}
