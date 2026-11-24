<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Domain\Entity\WizardField;
use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStep;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStepField;

final class FormWizardTwigFunctionTest extends IntegrationTestCase
{
    public function testItRendersTheWizardPostingToItsOwnRoute(): void
    {
        $this->createWizard('twig-wizard');
        $this->pushRequest();

        $html = $this->render('{{ form_wizard("twig-wizard") }}');

        self::assertStringContainsString('action="/_wizard/twig-wizard"', $html);
        self::assertStringContainsString('wizard_flow[step-contact][name]', $html);
    }

    public function testUnknownFormRendersNothing(): void
    {
        $this->pushRequest();

        self::assertSame('', trim($this->render('{{ form_wizard("unknown") }}')));
    }

    public function testWithoutRequestItRendersNothing(): void
    {
        $this->createWizard('twig-wizard');

        self::assertSame('', trim($this->render('{{ form_wizard("twig-wizard") }}')));
    }

    private function render(string $template): string
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->createTemplate($template)->render();
    }

    private function pushRequest(): void
    {
        $request = Request::create('/some-page');
        $request->setSession(new Session(new MockArraySessionStorage()));

        $stack = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $stack);
        $stack->push($request);
    }

    private function createWizard(string $uuid): void
    {
        $wizard = new WizardForm($uuid);
        $wizard->setTitle('Twig wizard');
        $wizard->setPaymentSettings($wizard->getPaymentSettings()->withPaymentMode(PaymentMode::None));

        $step = new WizardStep('step-contact');
        $step->setTitle('Contact');
        $wizard->addStep($step);

        $field = new WizardField('field-name');
        $field->setName('name');
        $field->setLabel('Name');
        $field->setType('text');
        $step->addStepField(new WizardStepField($step, $field, 'step-field-name'));

        $this->em->persist($field);
        $this->em->persist($wizard);
        $this->em->flush();
    }
}
