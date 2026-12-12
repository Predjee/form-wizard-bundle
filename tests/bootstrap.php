<?php

declare(strict_types=1);

use Symfony\Component\Filesystem\Filesystem;

require dirname(__DIR__) . '/vendor/autoload.php';

// The test kernel runs without debug, so its container and Twig cache never notice source changes.
new Filesystem()->remove(sys_get_temp_dir() . '/hive_bundle/cache');
