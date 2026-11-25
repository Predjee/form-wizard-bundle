<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Shared;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionFactoryInterface;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\Entity\ExtendedWizardForm;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\Entity\ExtendedWizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Kernel\ExtendedModelTestKernel;

/**
 * Host entities extending both aggregate roots: created through the factories, persisted, reloaded and edited
 * through the form admin API with an admin section for the extra column (FW-703f).
 */
final class ExtendedModelFunctionalTest extends FunctionalTestCase
{
    public function testTheDefaultEntitiesNoLongerMapTheTables(): void
    {
        self::assertTrue($this->em->getClassMetadata(WizardForm::class)->isMappedSuperclass);
        self::assertTrue($this->em->getClassMetadata(WizardSubmission::class)->isMappedSuperclass);
        self::assertSame('fw_forms', $this->em->getClassMetadata(ExtendedWizardForm::class)->getTableName());
        self::assertSame('fw_submission', $this->em->getClassMetadata(ExtendedWizardSubmission::class)->getTableName());
    }

    public function testTheExtraFormColumnRoundTripsThroughTheAdminApi(): void
    {
        $this->send('POST', '/admin/api/fw/forms', [
            'title' => 'Walk',
            'costCenter' => 'CC-1',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $this->json()['id'];
        self::assertIsString($id);
        self::assertSame('CC-1', $this->json()['costCenter']);

        $this->em->clear();
        $form = self::service(WizardFormRepositoryInterface::class)->findByUuid($id);
        self::assertInstanceOf(ExtendedWizardForm::class, $form);
        self::assertSame('CC-1', $form->getCostCenter());

        $this->send('PUT', '/admin/api/fw/forms/' . $id, [
            'title' => 'Walk',
            'costCenter' => 'CC-2',
        ]);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/admin/api/fw/forms/' . $id);
        self::assertSame('CC-2', $this->json()['costCenter']);

        $this->em->clear();
        $form = $this->em->find(ExtendedWizardForm::class, $id);
        self::assertInstanceOf(ExtendedWizardForm::class, $form);
        self::assertSame('CC-2', $form->getCostCenter());
    }

    public function testTheSubmissionFactoryCreatesTheConfiguredModel(): void
    {
        $form = new ExtendedWizardForm('walk');
        $form->setTitle('Walk');
        $this->em->persist($form);

        $submission = self::service(WizardSubmissionFactoryInterface::class)->createNew();
        self::assertInstanceOf(ExtendedWizardSubmission::class, $submission);
        $submission->setForm($form);
        $submission->setStatus(SubmissionStatus::Completed);
        $submission->setData([
            'contact' => [
                'email' => 'walker@example.test',
            ],
        ]);
        $submission->setExternalReference('ERP-42');
        $this->em->persist($submission);
        $this->em->flush();
        $uuid = $submission->getUuid();
        $this->em->clear();

        $reloaded = $this->em->find(ExtendedWizardSubmission::class, $uuid);
        self::assertInstanceOf(ExtendedWizardSubmission::class, $reloaded);
        self::assertSame('ERP-42', $reloaded->getExternalReference());
        self::assertInstanceOf(ExtendedWizardForm::class, $reloaded->getForm());
        self::assertSame('walk', $reloaded->getForm()->getUuid());
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return ExtendedModelTestKernel::class;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private static function service(string $id): object
    {
        $service = static::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function send(string $method, string $uri, array $payload): void
    {
        $this->client->disableReboot();
        $this->client->request($method, $uri, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode($payload, \JSON_THROW_ON_ERROR));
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
