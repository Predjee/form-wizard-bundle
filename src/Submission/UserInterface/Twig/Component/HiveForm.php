<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Twig\Component;

use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * `<twig:HiveForm id="<uuid>" />`; registered only when symfony/ux-twig-component is installed.
 *
 * @internal
 */
#[AsTwigComponent('HiveForm', template: '@YiggleHive/submission/wizard/HiveForm.html.twig')]
final class HiveForm
{
    public string $id = '';
}
