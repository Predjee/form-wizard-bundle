<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Shared;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionFactoryInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Fixtures\Extension\Entity\ExtendedForm;
use Yiggle\Hive\Tests\Fixtures\Extension\Entity\ExtendedSubmission;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Kernel\ExtendedModelTestKernel;

/**
 * Host entities extending both aggregate roots: created through the factories, persisted, reloaded and edited
 * through the form admin API with an admin section for the extra column.
 */
final class ExtendedModelFunctionalTest extends FunctionalTestCase
{
    public function testTheDefaultEntitiesNoLongerMapTheTables(): void
    {
        self::assertTrue($this->em->getClassMetadata(Form::class)->isMappedSuperclass);
        self::assertTrue($this->em->getClassMetadata(Submission::class)->isMappedSuperclass);
        self::assertSame('hive_forms', $this->em->getClassMetadata(ExtendedForm::class)->getTableName());
        self::assertSame('hive_submission', $this->em->getClassMetadata(ExtendedSubmission::class)->getTableName());
    }

    public function testTheExtraFormColumnRoundTripsThroughTheAdminApi(): void
    {
        $this->send('POST', '/admin/api/hive/forms', [
            'title' => 'Walk',
            'costCenter' => 'CC-1',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $this->json()['id'];
        self::assertIsString($id);
        self::assertSame('CC-1', $this->json()['costCenter']);

        $this->em->clear();
        $form = self::service(FormRepositoryInterface::class)->findByUuid($id);
        self::assertInstanceOf(ExtendedForm::class, $form);
        self::assertSame('CC-1', $form->getCostCenter());

        $this->send('PUT', '/admin/api/hive/forms/' . $id, [
            'title' => 'Walk',
            'costCenter' => 'CC-2',
        ]);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/admin/api/hive/forms/' . $id);
        self::assertSame('CC-2', $this->json()['costCenter']);

        $this->em->clear();
        $form = $this->em->find(ExtendedForm::class, $id);
        self::assertInstanceOf(ExtendedForm::class, $form);
        self::assertSame('CC-2', $form->getCostCenter());
    }

    public function testTheSubmissionFactoryCreatesTheConfiguredModel(): void
    {
        $form = new ExtendedForm('walk');
        $form->setTitle('Walk');
        $this->em->persist($form);

        $submission = self::service(SubmissionFactoryInterface::class)->createNew();
        self::assertInstanceOf(ExtendedSubmission::class, $submission);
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

        $reloaded = $this->em->find(ExtendedSubmission::class, $uuid);
        self::assertInstanceOf(ExtendedSubmission::class, $reloaded);
        self::assertSame('ERP-42', $reloaded->getExternalReference());
        self::assertInstanceOf(ExtendedForm::class, $reloaded->getForm());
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
