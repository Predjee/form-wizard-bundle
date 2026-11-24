<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional;

use League\Flysystem\FilesystemOperator;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentMode;
use Yiggle\FormWizardBundle\Domain\Entity\WizardField;
use Yiggle\FormWizardBundle\Domain\Entity\WizardForm;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStep;
use Yiggle\FormWizardBundle\Domain\Entity\WizardStepField;
use Yiggle\FormWizardBundle\Domain\Entity\WizardSubmission;
use Yiggle\FormWizardBundle\Domain\Model\File\FileReference;

final class FileUploadFunctionalTest extends FunctionalTestCase
{
    private const string FIELD = 'wizard_flow[documents][doc]';

    private string $pdf;

    private string $text;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $dir = sys_get_temp_dir() . '/fw_bundle/fixtures';
        @mkdir($dir, 0777, true);
        $this->pdf = $dir . '/medical.pdf';
        file_put_contents($this->pdf, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
        $this->text = $dir . '/fake.pdf';
        file_put_contents($this->text, 'just some text pretending to be a PDF');
        $this->wizard();
    }

    public function testUploadSurvivesStepsAndMovesToTheSubmission(): void
    {
        $crawler = $this->client->request('GET', '/_wizard/uploads');
        self::assertSame('multipart/form-data', $crawler->filter('form')->attr('enctype'));
        $crawler = $this->next($crawler, $this->pdf);

        self::assertCount(1, $crawler->filter('input[name="wizard_flow[contact][name]"]'));
        $crawler = $this->client->submit($crawler->filter('button[name$="[back]"]')->form());

        self::assertSame('medical.pdf', trim($crawler->filter('.yw-file-name')->text()));
        $crawler = $this->next($crawler);
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'wizard_flow[contact][name]' => 'Ann',
        ]));

        $submission = $this->em->getRepository(WizardSubmission::class)->findAll()[0];
        $files = FileReference::listFrom($submission->getData()['documents']['doc'] ?? null);
        self::assertCount(1, $files);
        self::assertSame('medical.pdf', $files[0]->name);
        self::assertSame('application/pdf', $files[0]->mimeType);
        self::assertTrue($this->filesystem()->fileExists('submissions/' . $submission->getUuid() . '/' . $files[0]->id));
        self::assertFalse($this->filesystem()->fileExists('tmp/' . $files[0]->id));
    }

    public function testContentDecidesTheTypeNotTheExtension(): void
    {
        $crawler = $this->next($this->client->request('GET', '/_wizard/uploads'), $this->text);

        self::assertStringContainsString('"fake.pdf" is not an allowed file type.', $crawler->filter('.yw-file-upload')->text());
        self::assertCount(0, $crawler->filter('input[name="wizard_flow[contact][name]"]'));
    }

    public function testRequiredUploadCannotBeSkipped(): void
    {
        $crawler = $this->next($this->client->request('GET', '/_wizard/uploads'));

        self::assertCount(0, $crawler->filter('input[name="wizard_flow[contact][name]"]'));
        self::assertCount(1, $crawler->filter('.yw-file-upload .yw-error, .yw-file-upload [id$="_error1"]'));
    }

    public function testOtherVisitorsFilesCannotBeClaimed(): void
    {
        $foreign = FileReference::create('secret.pdf', 10, 'application/pdf');
        $this->filesystem()->write('tmp/' . $foreign->id, 'secret');

        $crawler = $this->client->request('GET', '/_wizard/uploads');
        $values = $crawler->filter('button[name$="[next]"]')->form()->getPhpValues();
        $values['wizard_flow']['documents']['doc']['kept'] = [$foreign->id];
        $values['wizard_flow']['next'] = '';
        $crawler = $this->client->request('POST', '/_wizard/uploads', $values);

        self::assertCount(0, $crawler->filter('.yw-file-name'));
        self::assertCount(0, $crawler->filter('input[name="wizard_flow[contact][name]"]'));
    }

    public function testRemovedFileIsDropped(): void
    {
        $crawler = $this->next($this->client->request('GET', '/_wizard/uploads'), $this->pdf);
        $crawler = $this->client->submit($crawler->filter('button[name$="[back]"]')->form());
        $form = $crawler->filter('button[name$="[next]"]')->form();
        $remove = $form[self::FIELD . '[remove]'];
        self::assertIsArray($remove);
        self::assertInstanceOf(ChoiceFormField::class, $remove[0]);
        $remove[0]->tick();
        $crawler = $this->client->submit($form);

        self::assertCount(0, $crawler->filter('.yw-file-name'));
        self::assertCount(0, $crawler->filter('input[name="wizard_flow[contact][name]"]'), 'The field is required, so the step stays open.');
    }

    public function testAdminDownloadOnlyServesFilesOfTheSubmission(): void
    {
        $crawler = $this->next($this->client->request('GET', '/_wizard/uploads'), $this->pdf);
        $this->client->submit($crawler->filter('button[name$="[finish]"]')->form([
            'wizard_flow[contact][name]' => 'Ann',
        ]));
        $submission = $this->em->getRepository(WizardSubmission::class)->findAll()[0];
        $file = FileReference::listFrom($submission->getData()['documents']['doc'])[0];

        $this->client->request('GET', sprintf('/admin/api/fw/submissions/%s/files/%s', $submission->getUuid(), $file->id));
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/octet-stream');
        self::assertStringContainsString('attachment; filename=medical.pdf', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringStartsWith('%PDF', (string) $this->client->getInternalResponse()->getContent());

        $this->expectOutputRegex('/NotFoundHttpException/');
        $this->client->request('GET', sprintf('/admin/api/fw/submissions/%s/files/%s', $submission->getUuid(), str_repeat('a', 32)));
        self::assertResponseStatusCodeSame(404);
    }

    private function next(Crawler $crawler, ?string $upload = null): Crawler
    {
        $form = $crawler->filter('button[name$="[next]"], button[name$="[finish]"]')->first()->form();
        if ($upload !== null) {
            $field = $form[self::FIELD . '[upload]'];
            self::assertInstanceOf(FileFormField::class, $field);
            $field->upload($upload);
        }

        return $this->client->submit($form);
    }

    private function filesystem(): FilesystemOperator
    {
        $filesystem = self::getContainer()->get('yiggle_form_wizard.uploads.filesystem');
        self::assertInstanceOf(FilesystemOperator::class, $filesystem);

        return $filesystem;
    }

    private function wizard(): void
    {
        $this->client->disableReboot();
        $wizard = new WizardForm('uploads');
        $wizard->setTitle('Uploads');
        $wizard->setPaymentSettings($wizard->getPaymentSettings()->withPaymentMode(PaymentMode::None));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableAdminMails(true));
        $wizard->setMailSettings($wizard->getMailSettings()->withDisableCustomerMails(true));
        foreach ([['documents', 'doc', 'file_upload', [
            'kinds' => ['pdf'],
        ]], ['contact', 'name', 'text', []]] as $position => [$stepId, $name, $type, $config]) {
            $step = new WizardStep($stepId);
            $step->setTitle(ucfirst($stepId));
            $step->setPosition($position);
            $wizard->addStep($step);
            $field = new WizardField($stepId . '-' . $name);
            $field->setName($name);
            $field->setLabel($name);
            $field->setType($type);
            $field->setConfig($config);
            $link = new WizardStepField($step, $field);
            $link->setRequired(true);
            $step->addStepField($link);
            $this->em->persist($field);
        }
        $this->em->persist($wizard);
        $this->em->flush();
    }
}
