<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Unit\Submission\UserInterface\Flow;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Submission\UserInterface\Flow\SubmissionFlowResult;

final class SubmissionFlowResultTest extends TestCase
{
    private const string PAYMENT = 'https://www.mollie.com/checkout/select-method/abc';

    public function testAPageLoadGoesToTheOtherSiteByRedirect(): void
    {
        $result = SubmissionFlowResult::redirectOutOfFrame(new Request(), new Form('form'), self::PAYMENT);

        self::assertInstanceOf(RedirectResponse::class, $result->response);
        self::assertSame(self::PAYMENT, $result->response->getTargetUrl());
    }

    public function testATurboFrameRendersTheWayOutInsteadOfARedirectItCannotFollow(): void
    {
        $request = new Request();
        $request->headers->set('Turbo-Frame', 'hive-frame-form');

        $result = SubmissionFlowResult::redirectOutOfFrame($request, new Form('form'), self::PAYMENT);

        self::assertNull($result->response);
        self::assertSame(self::PAYMENT, $result->viewData['leaveTo']);
        self::assertSame('form', $result->viewData['formId']);
    }

    public function testOnlyAWebAddressIsFollowed(): void
    {
        $this->expectException(\UnexpectedValueException::class);

        SubmissionFlowResult::redirectOutOfFrame(new Request(), new Form('form'), 'javascript:alert(document.cookie)');
    }
}
