<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Form;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * FW-911: a save from an older revision is rejected so two editors cannot overwrite each other; a save without a
 * revision keeps working for older integrations.
 */
final class FormRevisionConflictFunctionalTest extends FunctionalTestCase
{
    public function testSecondSaveFromTheSameRevisionIsRejected(): void
    {
        $id = $this->createForm();
        $this->client->request('GET', '/admin/api/fw/forms/' . $id);
        $loaded = $this->json();
        self::assertSame(1, $loaded['revision']);

        $this->put($id, [
            ...$loaded,
            'title' => 'First editor',
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame(2, $this->json()['revision']);

        $this->put($id, [
            ...$loaded,
            'title' => 'Second editor',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertSame('Someone else changed this form. Reload to see their changes.', $this->json()['detail']);

        self::assertSame('First editor', $this->storedTitle($id));
    }

    public function testSaveWithoutRevisionIsNotChecked(): void
    {
        $id = $this->createForm();
        $this->client->request('GET', '/admin/api/fw/forms/' . $id);
        $loaded = $this->json();
        unset($loaded['revision']);

        $this->put($id, [
            ...$loaded,
            'title' => 'First',
        ]);
        self::assertResponseIsSuccessful();
        $this->put($id, [
            ...$loaded,
            'title' => 'Second',
        ]);
        self::assertResponseIsSuccessful();

        self::assertSame(3, $this->json()['revision']);
        self::assertSame('Second', $this->storedTitle($id));
    }

    private function createForm(): string
    {
        $this->client->disableReboot();
        $this->send('POST', '/admin/api/fw/forms', [
            'title' => 'Original',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $this->json()['id'];
        self::assertIsString($id);

        return $id;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function put(string $id, array $payload): void
    {
        $this->send('PUT', '/admin/api/fw/forms/' . $id, $payload);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function send(string $method, string $uri, array $payload): void
    {
        $this->client->request($method, $uri, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT_LANGUAGE' => 'en',
        ], content: json_encode($payload, \JSON_THROW_ON_ERROR));
    }

    private function storedTitle(string $id): string
    {
        $this->em->clear();
        $form = $this->em->find(WizardForm::class, $id);
        self::assertNotNull($form);

        return $form->getTitle();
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
