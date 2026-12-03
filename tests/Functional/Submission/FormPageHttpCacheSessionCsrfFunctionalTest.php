<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

/**
 * ADR 018 with a session-based CSRF token: the token lives in the session, so even the first view is private and
 * nothing a visitor sees reaches a shared cache.
 */
final class FormPageHttpCacheSessionCsrfFunctionalTest extends FormPageHttpCacheTestCase
{
    public function testTheFirstViewIsPrivate(): void
    {
        $this->createWizard();

        $this->client->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();
        $this->assertPrivate($this->client->getResponse());
    }

    public function testAPostedStepAndTheViewsAfterItArePrivate(): void
    {
        $this->createWizard();

        $this->assertPrivate($this->postFirstStep());

        $this->client->request('GET', self::PAGE);
        self::assertResponseIsSuccessful();
        $this->assertPrivate($this->client->getResponse());
    }
}
