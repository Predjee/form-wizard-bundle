<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration\Submission\UserInterface\Twig;

use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Tests\Integration\IntegrationTestCase;

final class HiveFormTwigFunctionTest extends IntegrationTestCase
{
    public function testItRendersTheWizardPostingToItsOwnRoute(): void
    {
        $this->createWizard('twig-wizard');
        $this->pushRequest();

        $html = $this->render('{{ hive_form("twig-wizard") }}');

        self::assertStringContainsString('action="/_wizard/twig-wizard"', $html);
        self::assertStringContainsString('wizard_flow[step-contact][name]', $html);
    }

    #[IgnoreDeprecations]
    public function testTheNameFromBeforeTheRenameStillRendersTheForm(): void
    {
        $this->createWizard('twig-wizard');
        $this->pushRequest();

        $this->expectUserDeprecationMessage('Since yiggle/hive-bundle 0.6: The "form_wizard" Twig function is deprecated, use "hive_form" instead; it will be removed in 1.0.');
        $html = $this->render('{{ form_wizard("twig-wizard") }}');

        self::assertStringContainsString('action="/_wizard/twig-wizard"', $html);
    }

    public function testUnknownFormRendersNothing(): void
    {
        $this->pushRequest();

        self::assertSame('', trim($this->render('{{ hive_form("unknown") }}')));
    }

    public function testWithoutRequestItRendersNothing(): void
    {
        $this->createWizard('twig-wizard');

        self::assertSame('', trim($this->render('{{ hive_form("twig-wizard") }}')));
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
        $wizard = new Form($uuid);
        $wizard->setTitle('Twig wizard');

        $step = new Step('step-contact');
        $step->setTitle('Contact');
        $wizard->addStep($step);

        $field = new Field('field-name');
        $field->setName('name');
        $field->setLabel('Name');
        $field->setType('text');
        $step->addStepField(new StepField($step, $field, 'step-field-name'));

        $this->em->persist($field);
        $this->em->persist($wizard);
        $this->em->flush();
    }
}
