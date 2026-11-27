# Captcha

> **Who is this for:** developers who protect forms with a captcha service other than Cloudflare Turnstile.
> **What you will know:** how to write a verifier, render its widget and make the bundle use it.

| `@api` type | Role |
|-------------|------|
| `Submission\Application\Security\CaptchaVerifierInterface` | Names the widget and verifies its token on the server. |

The bundle aliases the interface only when `spam_protection.captcha.provider` is `turnstile`. Leave the provider
`null` and alias the interface to your own verifier instead. The widget renders on the last step of every form
with *Ask captcha* ticked, and the token is verified before anything is stored.

## 1. Write the verifier

```php
// src/FormWizard/FriendlyCaptchaVerifier.php
<?php

declare(strict_types=1);

namespace App\FormWizard;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Yiggle\FormWizardBundle\Submission\Application\Security\CaptchaVerifierInterface;

final readonly class FriendlyCaptchaVerifier implements CaptchaVerifierInterface
{
    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire(env: 'FRIENDLY_CAPTCHA_SITE_KEY')] private string $siteKey,
        #[Autowire(env: 'FRIENDLY_CAPTCHA_SECRET')] private string $secret,
    ) {
    }

    public function responseField(): string
    {
        return 'frc-captcha-response';
    }

    public function widgetTemplate(): string
    {
        return 'form_wizard/captcha.html.twig';
    }

    public function siteKey(): string
    {
        return $this->siteKey;
    }

    public function verify(string $token, ?string $clientIp): bool
    {
        if ($token === '') {
            return false;
        }

        try {
            $result = $this->httpClient->request('POST', 'https://global.frcapi.com/api/v2/captcha/siteverify', [
                'headers' => ['X-API-Key' => $this->secret],
                'json' => ['response' => $token, 'sitekey' => $this->siteKey],
            ])->toArray(false);
        } catch (ExceptionInterface) {
            return false;
        }

        return ($result['success'] ?? false) === true;
    }
}
```

`verify()` must never throw: an unreachable service counts as a failed check, so the visitor sees an error and can
try again.

## 2. Render the widget

The template receives `site_key`. Put the widget inside an element with `yw_class('captcha')`, and make sure it
posts its token in the field `responseField()` names.

```twig
{# templates/form_wizard/captcha.html.twig #}
<div class="{{ yw_class('captcha') }}">
    <div class="frc-captcha" data-sitekey="{{ site_key }}"></div>
</div>
```

The wizard updates through a Turbo frame, so a script that scans the page once on load misses a widget rendered
later. Start the widget from a Stimulus controller's `connect()`, the way the bundle's Turnstile controller does,
see [Stimulus controllers](stimulus.md).

## 3. Register it

```yaml
# config/services.yaml
Yiggle\FormWizardBundle\Submission\Application\Security\CaptchaVerifierInterface: '@App\FormWizard\FriendlyCaptchaVerifier'
```

Allow the service's script and frame in your Content Security Policy.
