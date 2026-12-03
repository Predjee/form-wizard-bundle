<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Submission;

use Yiggle\FormWizardBundle\Tests\Kernel\StatelessCsrfTestKernel;

/**
 * ADR 018 with the stateless `submit` CSRF token: a visitor's first view starts no session and stays public; once
 * the visitor posts, Symfony's session listener makes every response private.
 */
final class FormPageHttpCacheFunctionalTest extends FormPageHttpCacheTestCase
{
    public function testTheFirstViewStartsNoSessionAndStaysPublic(): void
    {
        $this->createWizard();

        $this->client->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();
        $this->assertShared($this->client->getResponse());
    }

    public function testAPostedStepAndTheViewsAfterItArePrivate(): void
    {
        $this->createWizard();

        $this->assertPrivate($this->postFirstStep());

        $this->client->request('GET', self::PAGE);
        self::assertResponseIsSuccessful();
        $this->assertPrivate($this->client->getResponse());
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return StatelessCsrfTestKernel::class;
    }
}
