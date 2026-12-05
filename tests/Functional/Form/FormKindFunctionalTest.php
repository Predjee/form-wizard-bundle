<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Form;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\WorkshopFormKind;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * A form of another kind starts with the kind's required steps, keeps them and only takes the kind's field types
 * (FW-992).
 */
final class FormKindFunctionalTest extends FunctionalTestCase
{
    public function testAFormOfAKindStartsWithItsRequiredStep(): void
    {
        $form = $this->create();

        self::assertCount(1, $form['steps']);
        self::assertSame('Participant', $form['steps'][0]['title']);
        $stored = $this->em->getRepository(WizardForm::class)->findOneBy([
            'uuid' => $form['id'],
        ]);
        self::assertInstanceOf(WizardForm::class, $stored);
        self::assertSame(WorkshopFormKind::KEY, $stored->getKind());
        self::assertSame(WorkshopFormKind::REQUIRED_STEP, $stored->getOrderedSteps()[0]->getKindStep());
    }

    public function testTheRequiredStepKeepsItsMarkWhenSavedAndCannotBeRemoved(): void
    {
        $form = $this->create();
        $form['steps'][0]['title'] = 'Who comes';
        $form['steps'][0]['fields'] = [[
            'type' => 'email',
            'name' => 'email',
            'label' => 'E-mail',
        ]];

        $this->send('PUT', '/admin/api/fw/forms/' . $form['id'], $form);
        self::assertResponseIsSuccessful();
        $form = $this->json();
        self::assertSame('Who comes', $form['steps'][0]['title']);

        $this->send('PUT', '/admin/api/fw/forms/' . $form['id'], [
            ...$form,
            'steps' => [[
                'title' => 'Another step',
                'fields' => [],
            ]],
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('Participant', $this->json()['message']);
    }

    public function testAFieldTypeTheKindDoesNotOfferIsRefused(): void
    {
        $form = $this->create();
        $form['steps'][0]['fields'] = [[
            'type' => 'textarea',
            'name' => 'remarks',
            'label' => 'Remarks',
        ]];

        $this->send('PUT', '/admin/api/fw/forms/' . $form['id'], $form);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame($form['steps'][0]['id'], $this->json()['location']['step'] ?? null);
    }

    public function testAnUnknownKindIsRefused(): void
    {
        $this->send('POST', '/admin/api/fw/forms?kind=uninstalled', [
            'title' => 'Nothing',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testAFormWithoutKindIsTheBundlesOwn(): void
    {
        $this->client->disableReboot();
        $this->send('POST', '/admin/api/fw/forms', [
            'title' => 'Plain',
        ]);
        self::assertResponseIsSuccessful();

        $stored = $this->em->getRepository(WizardForm::class)->findOneBy([
            'uuid' => $this->json()['id'],
        ]);
        self::assertInstanceOf(WizardForm::class, $stored);
        self::assertSame('form', $stored->getKind());
        self::assertSame([], $stored->getOrderedSteps());
    }

    /**
     * @return array<string, mixed>
     */
    private function create(): array
    {
        $this->client->disableReboot();
        $this->send('POST', '/admin/api/fw/forms?kind=' . WorkshopFormKind::KEY, [
            'title' => 'Workshop',
        ]);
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
