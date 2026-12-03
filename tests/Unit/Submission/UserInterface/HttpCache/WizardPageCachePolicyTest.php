<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\UserInterface\HttpCache;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\HttpCacheBundle\Cache\SuluHttpCache;
use Sulu\Bundle\HttpCacheBundle\CacheLifetime\CacheLifetimeEnhancer;
use Sulu\Bundle\HttpCacheBundle\CacheLifetime\CacheLifetimeRequestStore;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Yiggle\FormWizardBundle\Form\Domain\Model\AvailabilitySettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityCounterInterface;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityService;
use Yiggle\FormWizardBundle\Submission\UserInterface\HttpCache\WizardPageCachePolicy;

final class WizardPageCachePolicyTest extends TestCase
{
    private const string NOW = '2026-12-03 12:00:00';

    private const int TEMPLATE_LIFETIME = 86400;

    public function testAFirstViewKeepsSulusPublicHeaders(): void
    {
        $request = Request::create('/contact');
        $response = $this->render($request, new WizardForm('form'));

        self::assertTrue($response->headers->hasCacheControlDirective('public'));
        self::assertSame((string) self::TEMPLATE_LIFETIME, $response->headers->get(SuluHttpCache::HEADER_REVERSE_PROXY_TTL));
    }

    /**
     * @return iterable<string, array{Request}>
     */
    public static function visitorStateRequests(): iterable
    {
        yield 'a POST' => [Request::create('/contact', 'POST')];
        yield 'a step loaded in the frame' => [
            Request::create('/contact', server: [
                'HTTP_TURBO_FRAME' => 'wizard',
            ])];
        yield 'a prefill link' => [Request::create('/contact?name=Ann')];
        yield 'a return URL' => [Request::create('/contact?return_to=/thanks')];
        yield 'a visitor with a session' => [
            Request::create('/contact', cookies: [
                'MOCKSESSID' => 'abc',
            ])];
    }

    #[DataProvider('visitorStateRequests')]
    public function testARequestWithVisitorStateIsPrivate(Request $request): void
    {
        if ($request->cookies->has('MOCKSESSID')) {
            $request->setSession(new Session(new MockArraySessionStorage()));
        }

        $this->assertPrivate($this->render($request, new WizardForm('form')));
    }

    public function testAFinishedFormIsPrivate(): void
    {
        $this->assertPrivate($this->render(Request::create('/contact'), new WizardForm('form'), [
            'isCompleted' => true,
        ]));
    }

    public function testAPageWithoutAMountedFormIsLeftAlone(): void
    {
        $policy = $this->policy(new RequestStack());

        self::assertFalse($policy->isPrivate(Request::create('/contact', 'POST')));
    }

    public function testTheLifetimeEndsWhenTheFormCloses(): void
    {
        $form = $this->form(openUntil: '2026-12-03 13:00:00');

        $response = $this->render(Request::create('/contact'), $form);

        self::assertSame('3600', $response->headers->get(SuluHttpCache::HEADER_REVERSE_PROXY_TTL));
    }

    public function testAClosedFormKeepsTheTemplateLifetime(): void
    {
        self::assertNull($this->policy(new RequestStack())->sharedLifetime($this->form(openUntil: '2026-12-01 00:00:00')));
    }

    public function testALimitedNumberOfPlacesCapsTheLifetimeToTheReservationTime(): void
    {
        $form = $this->form(maxRegistrations: 10, openUntil: '2026-12-10 00:00:00');

        self::assertSame(1800, $this->policy(new RequestStack())->sharedLifetime($form));
    }

    /**
     * @param array<string, mixed> $viewData
     */
    private function render(Request $request, WizardFormInterface $form, array $viewData = []): Response
    {
        $requests = new RequestStack();
        $requests->push($request);
        $lifetimes = new CacheLifetimeRequestStore($requests);
        $lifetimes->setCacheLifetime(self::TEMPLATE_LIFETIME);
        $policy = $this->policy($requests, $lifetimes);

        $policy->mounted($request, $form, $viewData);
        $response = new Response('page');
        (new CacheLifetimeEnhancer($lifetimes, 240, self::TEMPLATE_LIFETIME))->enhance($response);

        return $policy->isPrivate($request) ? $policy->makePrivate($response) : $response;
    }

    private function policy(RequestStack $requests, ?CacheLifetimeRequestStore $lifetimes = null): WizardPageCachePolicy
    {
        $clock = new MockClock(self::NOW);

        return new WizardPageCachePolicy(
            $lifetimes ?? new CacheLifetimeRequestStore($requests),
            new CapacityService($this->createStub(CapacityCounterInterface::class), 30, $clock),
            30,
            $clock,
        );
    }

    private function form(?int $maxRegistrations = null, ?string $openUntil = null): WizardForm
    {
        $form = new WizardForm('form');
        $form->setAvailabilitySettings(new AvailabilitySettings(
            $maxRegistrations,
            $openUntil !== null ? new \DateTimeImmutable($openUntil) : null,
        ));

        return $form;
    }

    private function assertPrivate(Response $response): void
    {
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertFalse($response->headers->hasCacheControlDirective('public'));
        self::assertFalse($response->headers->hasCacheControlDirective('s-maxage'));
        self::assertFalse($response->headers->has(SuluHttpCache::HEADER_REVERSE_PROXY_TTL));
    }
}
