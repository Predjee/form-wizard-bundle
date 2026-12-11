<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Flow;

use Symfony\Component\HttpFoundation\Request;
use Yiggle\Hive\Shared\Application\Url\SubmissionFlowQuery;
use Yiggle\Hive\Submission\Application\Security\ReturnUrlServiceInterface;
use Yiggle\Hive\Submission\UserInterface\HttpCache\VisitorSession;

/**
 * The page a visitor returns to after a form: the host page that embedded it, remembered per wizard in the session,
 * else the page asked for or the referring one, on this host only.
 *
 * @internal
 */
final readonly class FlowReturnUrl
{
    private const string SESSION_KEY = 'hive_return_to_';

    public function __construct(
        private ReturnUrlServiceInterface $returnUrls,
    ) {
    }

    public function remember(Request $request, string $formId): void
    {
        $session = $request->getSession();
        $key = self::SESSION_KEY . $formId;

        if ($request->query->has(SubmissionFlowQuery::RETURN_TO)) {
            $returnTo = $this->returnUrls->resolveReturnTo($request->getHost(), self::requested($request));
            if ($returnTo !== null) {
                $session->set($key, $returnTo);
            }

            return;
        }

        // A first view writes nothing; posts fall back to their own page or the referring page anyway.
        if ($request->isMethod('GET') && VisitorSession::exists($request) && ! $session->has($key)
            && ! str_starts_with($request->getPathInfo(), '/_hive/')) {
            $session->set($key, $request->getSchemeAndHttpHost() . $request->getPathInfo());
        }
    }

    public function of(Request $request, string $formId): ?string
    {
        $stored = $request->getSession()->get(self::SESSION_KEY . $formId);

        return $this->returnUrls->resolveReturnTo(
            $request->getHost(),
            \is_string($stored) ? $stored : null,
            self::requested($request),
        );
    }

    /**
     * Where to send the visitor after a finished form: the return page, else the page they are on.
     */
    public function afterFinishing(Request $request, string $formId): string
    {
        return $this->of($request, $formId) ?? $request->getSchemeAndHttpHost() . $request->getPathInfo();
    }

    private static function requested(Request $request): ?string
    {
        $candidate = $request->query->get(SubmissionFlowQuery::RETURN_TO) ?? $request->headers->get('referer');

        return \is_string($candidate) ? $candidate : null;
    }
}
