<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Form;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * One status (Draft / Online) on `published`; the old `published` and `enabled` keys keep working (FW-952).
 * A new form starts as a draft and cannot go online without questions (FW-926).
 */
final class FormStatusFunctionalTest extends FunctionalTestCase
{
    private const string ID = '0b9e3c1a-6f2d-4c7e-9a51-3d8f2b6e4a10';

    public function testTheStatusTakesTheFormOfflineAndTheOldKeyBringsItBack(): void
    {
        $this->createWizard();
        $form = $this->detail();
        self::assertSame('online', $form['status']);
        self::assertArrayNotHasKey('published', $form);
        self::assertArrayNotHasKey('enabled', $form);

        $this->send('PUT', '/admin/api/fw/forms/' . self::ID, [
            ...$form,
            'status' => 'draft',
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame('draft', $this->json()['status']);

        $this->client->catchExceptions(false);
        try {
            $this->client->request('GET', '/_wizard/' . self::ID);
            self::fail('A draft form is shown on the website.');
        } catch (NotFoundHttpException) {
        } finally {
            $this->client->catchExceptions(true);
        }

        $form = $this->detail();
        unset($form['status']);
        $this->send('PUT', '/admin/api/fw/forms/' . self::ID, [
            ...$form,
            'published' => true,
            'enabled' => false,
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame('online', $this->json()['status']);

        $this->client->request('GET', '/_wizard/' . self::ID);
        self::assertResponseIsSuccessful();
    }

    public function testAnUnknownStatusIsAFieldError(): void
    {
        $this->createWizard();

        $this->send('PUT', '/admin/api/fw/forms/' . self::ID, [
            ...$this->detail(),
            'status' => 'archived',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('status', $this->json()['property']);
    }

    public function testANewFormIsADraftAndCannotGoOnlineWithoutQuestions(): void
    {
        $this->client->disableReboot();
        $this->send('POST', '/admin/api/fw/forms', [
            'title' => 'New form',
        ]);
        self::assertResponseIsSuccessful();
        $form = $this->json();
        self::assertSame('draft', $form['status']);
        self::assertIsString($form['id']);

        $stored = $this->em->getRepository(WizardForm::class)->findOneBy([
            'uuid' => $form['id'],
        ]);
        self::assertInstanceOf(WizardForm::class, $stored);
        self::assertFalse($stored->isPublished());

        $this->send('PUT', '/admin/api/fw/forms/' . $form['id'], [
            ...$form,
            'status' => 'online',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('status', $this->json()['property']);
    }

    public function testANewFormCannotBeAddedOnlineWithoutQuestions(): void
    {
        $this->send('POST', '/admin/api/fw/forms', [
            'title' => 'New form',
            'status' => 'online',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('status', $this->json()['property']);
    }

    private function createWizard(): WizardForm
    {
        $this->client->disableReboot();
        $wizard = new WizardForm(self::ID);
        $wizard->setTitle('Status form');
        $step = new WizardStep('5c2a7e41-0d3b-4f6a-8e19-7b4c2d9f1a03');
        $step->setTitle('Contact');
        $wizard->addStep($step);
        $field = new WizardField('9e4f1b27-3a6c-4d8e-b250-6f1a3c7d2e84');
        $field->setName('name');
        $field->setLabel('Name');
        $field->setType('text');
        $step->addStepField(new WizardStepField($step, $field, 'c71d3e5a-8b2f-4a69-9d04-2e6b8f1c5a37'));
        $this->em->persist($field);
        $this->em->persist($wizard);
        $this->em->flush();

        return $wizard;
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(): array
    {
        $this->client->request('GET', '/admin/api/fw/forms/' . self::ID);
        self::assertResponseIsSuccessful();

        return $this->json();
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function send(string $method, string $uri, array $payload): void
    {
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
