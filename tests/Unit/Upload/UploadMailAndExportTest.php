<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Upload;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Translation\IdentityTranslator;
use Yiggle\Hive\Form\Application\Condition\ConditionEvaluator;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Definition\FormDefinition;
use Yiggle\Hive\Form\Domain\Model\Field;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Model\StepField;
use Yiggle\Hive\Form\Domain\Receipt\Receipt;
use Yiggle\Hive\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\Hive\Submission\Application\FieldValue\FieldValueMapper;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Tests\Support\Notification\BuildsSubmissionMailer;
use Yiggle\Hive\Upload\Application\Download\FileDownloadUrlGeneratorInterface;
use Yiggle\Hive\Upload\Application\Storage\FileStorageInterface;
use Yiggle\Hive\Upload\Domain\Model\FileReference;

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
        $exporter = new SubmissionCsvExporter(new \Yiggle\Hive\Submission\Application\Receipt\SubmissionReceipts($this->prices()), new FieldValueMapper(), new IdentityTranslator(), new ConditionEvaluator(), new \Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry(new \Symfony\Component\DependencyInjection\ServiceLocator([])), downloads: $this->downloads());
        $wizard = $this->wizard('link');
        $rows = $exporter->rowsForSubmission($wizard, $this->submission($wizard));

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
        $storage = $this->createStub(FileStorageInterface::class);
        $storage->method('readStream')->willReturnCallback(static fn () => fopen('php://memory', 'rb'));

        self::submissionMailer($mailer, new FieldValueMapper(), new IdentityTranslator(), 'noreply@example.test', 'Forms', new ConditionEvaluator(), $this->prices(), files: $storage, downloads: $this->downloads())
            ->sendSubmissionMails($this->wizard($delivery), $this->submission());

        self::assertCount(2, $sent);

        return [$sent[0], $sent[1]];
    }

    private function wizard(string $delivery): Form
    {
        $wizard = new Form('form');
        $wizard->rename('Uploads');
        $wizard->changeMailSettings($wizard->getMailSettings()->withCustomerEmailToField('email'));
        $wizard->changeMailSettings($wizard->getMailSettings()->withReceivers([[
            'type' => 'receiver',
            'email' => 'office@example.test',
        ]]));
        $step = new Step('step');
        $wizard->addStep($step);
        foreach ([
            'doc' => 'file_upload',
            'email' => 'email',
        ] as $name => $type) {
            $field = new Field($name . '-field');
            $field->rename($name);
            $field->relabel($name === 'doc' ? 'Document' : 'Email');
            $field->changeType($type);
            $field->configure($name === 'doc' ? [
                'adminMail' => $delivery,
            ] : []);
            $link = new StepField($step, $field);
            $link->includeInCustomerMail(true);
            $step->addStepField($link);
        }

        return $wizard;
    }

    private function submission(?Form $answered = null): SubmissionInterface
    {
        $submission = $this->createStub(SubmissionInterface::class);
        $submission->method('answeredForm')->willReturnArgument(0);
        $submission->method('getDefinition')->willReturn(FormDefinition::of($answered ?? $this->wizard('link')));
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
        $prices->method('getReceipt')->willReturn(new Receipt([], 0));

        return $prices;
    }

    private function downloads(): FileDownloadUrlGeneratorInterface
    {
        $downloads = $this->createStub(FileDownloadUrlGeneratorInterface::class);
        $downloads->method('generate')->willReturnCallback(static fn (string $submission, string $file): string => 'https://example.test/admin/file/' . $file);

        return $downloads;
    }
}
