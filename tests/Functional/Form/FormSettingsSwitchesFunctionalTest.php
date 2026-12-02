<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Form;

use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;

/**
 * The settings switches (ADR 015) are derived from the stored values and resolved on save.
 */
final class FormSettingsSwitchesFunctionalTest extends FunctionalTestCase
{
    public function testASwitchThatIsOnWithoutAValueIsRejectedWithAFieldError(): void
    {
        $this->send('POST', '/admin/api/fw/forms', [
            'title' => 'Limited',
            'limitRegistrations' => true,
            'maxRegistrations' => null,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $error = $this->json();
        self::assertSame('maxRegistrations', $error['property']);
        self::assertSame('Enter the maximum number of registrations, or turn off "Limit the number of registrations".', $error['detail']);
    }

    public function testSwitchesFollowTheStoredValuesAndOffClearsThem(): void
    {
        $this->send('POST', '/admin/api/fw/forms', [
            'title' => 'Limited',
            'limitRegistrations' => true,
            'maxRegistrations' => 25,
            'closedMessage' => 'Full',
            'sendCustomerMails' => false,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $form = $this->json();
        self::assertTrue($form['limitRegistrations']);
        self::assertFalse($form['closeOnDate']);
        self::assertTrue($form['sendAdminMails']);
        self::assertFalse($form['sendCustomerMails']);
        self::assertTrue($form['disableCustomerMails']);

        $id = $form['id'];
        self::assertIsString($id);
        $this->send('PUT', '/admin/api/fw/forms/' . $id, [
            ...$form,
            'limitRegistrations' => false,
            'closeOnDate' => false,
            'sendCustomerMails' => true,
        ]);

        self::assertResponseIsSuccessful();
        $form = $this->json();
        self::assertFalse($form['limitRegistrations']);
        self::assertNull($form['maxRegistrations']);
        self::assertNull($form['closedMessage']);
        self::assertTrue($form['sendCustomerMails']);
        self::assertFalse($form['disableCustomerMails']);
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
