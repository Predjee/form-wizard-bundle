<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Mail\Infrastructure\Symfony;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\RawMessage;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceipt;
use Yiggle\FormWizardBundle\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Tests\Support\Mail\BuildsSubmissionMailer;

final class SubmissionMailerConditionalMailTest extends TestCase
{
    use BuildsSubmissionMailer;

    /**
     * @param list<string> $expectedReceivers
     */
    #[DataProvider('answers')]
    public function testReceiversAndTextBlocksFollowTheAnswers(string $distance, array $expectedReceivers, string $expectedText): void
    {
        [$admin, $customer] = $this->send($distance);

        self::assertSame($expectedReceivers, array_map(static fn (Address $address): string => $address->getAddress(), $admin->getTo()));
        self::assertSame($expectedText, $customer->getContext()['introText']);
        self::assertSame('<p>Welcome</p>', $admin->getContext()['introText']);
    }

    /**
     * @return iterable<string, array{string, list<string>, string}>
     */
    public static function answers(): iterable
    {
        yield 'long route' => ['10', ['office@example.test', 'route@example.test'], "<p>Welcome</p>\n<p>Long route for Ann</p>"];
        yield 'short route' => ['5', ['office@example.test'], "<p>Welcome</p>\n<p>Short route</p>"];
        yield 'no match' => ['15', ['office@example.test'], '<p>Welcome</p>'];
    }

    public function testUnreadableRuleNeverMatches(): void
    {
        [$admin] = $this->send('10', [
            'match' => 'all',
            'rules' => [[
                'operator' => 'is',
            ]],
        ]);

        self::assertSame(['office@example.test'], array_map(static fn (Address $address): string => $address->getAddress(), $admin->getTo()));
    }

    /**
     * @param array<string, mixed>|null $routeRule
     * @return array{TemplatedEmail, TemplatedEmail}
     */
    private function send(string $distance, ?array $routeRule = null): array
    {
        $sent = [];
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(static function (RawMessage $message) use (&$sent): void {
            $sent[] = $message;
        });

        $wizard = new WizardForm('form');
        $wizard->setTitle('Walk');
        $wizard->setMailSettings($wizard->getMailSettings()->withCustomerEmailToField('email'));
        $wizard->setMailSettings($wizard->getMailSettings()->withMailTextAdmin('<p>Welcome</p>'));
        $wizard->setMailSettings($wizard->getMailSettings()->withMailTextCustomer('<p>Welcome</p>'));
        $wizard->setMailSettings($wizard->getMailSettings()->withReceivers([
            [
                'type' => 'receiver',
                'email' => 'office@example.test',
            ],
            [
                'type' => 'receiver',
                'email' => 'route@example.test',
                'conditions' => $routeRule ?? self::distanceIs('10'),
            ],
        ]));
        $wizard->setMailSettings($wizard->getMailSettings()->withCustomerTextBlocks([
            [
                'text' => '<p>Long route for {{name}}</p>',
                'conditions' => self::distanceIs('10'),
            ],
            [
                'text' => '<p>Short route</p>',
                'conditions' => self::distanceIs('5'),
            ],
        ]));

        $step = new WizardStep('route');
        $wizard->addStep($step);
        foreach ([
            'name' => 'text',
            'email' => 'email',
            'distance' => 'text',
        ] as $name => $type) {
            $field = new WizardField($name . '-field');
            $field->setName($name);
            $field->setType($type);
            $step->addStepField(new WizardStepField($step, $field));
        }

        $submission = $this->createStub(WizardSubmissionInterface::class);
        $submission->method('getData')->willReturn([
            'route' => [
                'name' => 'Ann',
                'email' => 'ann@example.test',
                'distance' => $distance,
            ],
        ]);
        $submission->method('getCurrency')->willReturn('EUR');

        $calculator = $this->createStub(PriceCalculatorInterface::class);
        $calculator->method('getReceipt')->willReturn(new WizardReceipt([], 0));

        self::submissionMailer($mailer, new FieldValueMapper(), $this->createStub(TranslatorInterface::class), 'noreply@example.test', 'Forms', new ConditionEvaluator(), $calculator)
            ->sendSubmissionMails($wizard, $submission);

        self::assertCount(2, $sent);
        self::assertInstanceOf(TemplatedEmail::class, $sent[0]);
        self::assertInstanceOf(TemplatedEmail::class, $sent[1]);

        return [$sent[0], $sent[1]];
    }

    /**
     * @return array<string, mixed>
     */
    private static function distanceIs(string $value): array
    {
        return [
            'match' => 'all',
            'rules' => [[
                'field' => [
                    'step' => 'route',
                    'name' => 'distance',
                ],
                'operator' => 'is',
                'value' => $value,
            ]],
        ];
    }
}
