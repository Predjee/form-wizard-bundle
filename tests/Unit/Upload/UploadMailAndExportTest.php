<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Upload;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\FormWizardBundle\Form\Application\Condition\ConditionEvaluator;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceipt;
use Yiggle\FormWizardBundle\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\FormWizardBundle\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Tests\Support\Mail\BuildsSubmissionMailer;
use Yiggle\FormWizardBundle\Upload\Application\Download\FileDownloadUrlGeneratorInterface;
use Yiggle\FormWizardBundle\Upload\Application\Storage\WizardFileStorageInterface;
use Yiggle\FormWizardBundle\Upload\Domain\Model\FileReference;

final class UploadMailAndExportTest extends TestCase
{
    use BuildsSubmissionMailer;

    private FileReference $file;

    #[\Override]
    protected function setUp(): void
    {
        $this->file = FileReference::create('medical.pdf', 4, 'application/pdf');
    }

    #[DataProvider('deliveries')]
    public function testAdminMailLinksOrAttachesAndCustomerOnlySeesNames(string $delivery, bool $attached): void
    {
        [$admin, $customer] = $this->send($delivery);

        $adminFile = $admin->getContext()['fields'][0]['files'][0];
        self::assertSame('medical.pdf', $adminFile['name']);
        self::assertSame($attached ? null : 'https://example.test/admin/file/' . $this->file->id, $adminFile['url']);
        self::assertCount($attached ? 1 : 0, $admin->getAttachments());
        self::assertSame([[
            'name' => 'medical.pdf',
            'url' => null,
        ]], $customer->getContext()['fields'][0]['files']);
        self::assertSame([], $customer->getAttachments());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function deliveries(): iterable
    {
        yield 'link' => ['link', false];
        yield 'attachment' => ['attachment', true];
    }

    public function testCsvShowsNameAndAdminLink(): void
    {
        $exporter = new SubmissionCsvExporter(new \Yiggle\FormWizardBundle\Submission\Application\Receipt\SubmissionReceipts($this->prices()), new FieldValueMapper(), new IdentityTranslator(), new ConditionEvaluator(), downloads: $this->downloads());
        $rows = $exporter->rowsForSubmission($this->wizard('link'), $this->submission());

        self::assertSame('medical.pdf https://example.test/admin/file/' . $this->file->id, $rows[0]['Document']);
    }

    /**
     * @return array{TemplatedEmail, TemplatedEmail}
     */
    private function send(string $delivery): array
    {
        $sent = [];
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(static function (RawMessage $message) use (&$sent): void {
            self::assertInstanceOf(TemplatedEmail::class, $message);
            $sent[] = $message;
        });
        $storage = $this->createStub(WizardFileStorageInterface::class);
        $storage->method('readStream')->willReturnCallback(static fn () => fopen('php://memory', 'rb'));

        self::submissionMailer($mailer, new FieldValueMapper(), new IdentityTranslator(), 'noreply@example.test', 'Forms', new ConditionEvaluator(), $this->prices(), files: $storage, downloads: $this->downloads())
            ->sendSubmissionMails($this->wizard($delivery), $this->submission());

        self::assertCount(2, $sent);

        return [$sent[0], $sent[1]];
    }

    private function wizard(string $delivery): WizardForm
    {
        $wizard = new WizardForm('form');
        $wizard->setTitle('Uploads');
        $wizard->setMailSettings($wizard->getMailSettings()->withCustomerEmailToField('email'));
        $wizard->setMailSettings($wizard->getMailSettings()->withReceivers([[
            'type' => 'receiver',
            'email' => 'office@example.test',
        ]]));
        $step = new WizardStep('step');
        $wizard->addStep($step);
        foreach ([
            'doc' => 'file_upload',
            'email' => 'email',
        ] as $name => $type) {
            $field = new WizardField($name . '-field');
            $field->setName($name);
            $field->setLabel($name === 'doc' ? 'Document' : 'Email');
            $field->setType($type);
            $field->setConfig($name === 'doc' ? [
                'adminMail' => $delivery,
            ] : []);
            $link = new WizardStepField($step, $field);
            $link->setIncludeInCustomerMail(true);
            $step->addStepField($link);
        }

        return $wizard;
    }

    private function submission(): WizardSubmissionInterface
    {
        $submission = $this->createStub(WizardSubmissionInterface::class);
        $submission->method('getData')->willReturn([
            'step' => [
                'doc' => [$this->file->toArray()],
                'email' => 'ann@example.test',
            ],
        ]);
        $submission->method('getUuid')->willReturn('sub-1');
        $submission->method('getCurrency')->willReturn('EUR');
        $submission->method('getCreatedAt')->willReturn(new \DateTimeImmutable());
        $submission->method('getReturnUrl')->willReturn('https://example.test/form');

        return $submission;
    }

    private function prices(): PriceCalculatorInterface
    {
        $prices = $this->createStub(PriceCalculatorInterface::class);
        $prices->method('getReceipt')->willReturn(new WizardReceipt([], 0));

        return $prices;
    }

    private function downloads(): FileDownloadUrlGeneratorInterface
    {
        $downloads = $this->createStub(FileDownloadUrlGeneratorInterface::class);
        $downloads->method('generate')->willReturnCallback(static fn (string $submission, string $file): string => 'https://example.test/admin/file/' . $file);

        return $downloads;
    }
}
