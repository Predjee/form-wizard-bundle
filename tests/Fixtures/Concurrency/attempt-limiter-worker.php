<?php

declare(strict_types=1);

use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Yiggle\FormWizardBundle\Submission\Application\Security\AttemptLimiter;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

[, $directory, $startAt, $max] = $_SERVER['argv'];

$limiter = new AttemptLimiter(
    new FilesystemAdapter('limiter', 0, $directory . '/cache'),
    new LockFactory(new FlockStore($directory . '/locks')),
);

// Every worker waits for the same moment, so the attempts really overlap.
while (microtime(true) < (float) $startAt) {
    usleep(500);
}

echo $limiter->attempt('discount', '10.0.0.1', (int) $max, 3600) ? 'passed' : 'refused';
