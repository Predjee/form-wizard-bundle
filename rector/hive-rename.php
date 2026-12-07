<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Yiggle\Hive\Shared\Infrastructure\Compat\FormWizardNames;

/*
 * Renames the class names from before Yiggle Hive (ADR 023) in a host: add this set to the host's rector.php with
 * $rectorConfig->sets([__DIR__ . '/vendor/yiggle/hive-bundle/rector/hive-rename.php']).
 */
return static function (RectorConfig $rectorConfig): void {
    $src = \dirname(__DIR__) . '/src';
    $renames = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php' || ! ctype_upper($file->getFilename()[0])) {
            continue;
        }

        $newName = FormWizardNames::NEW_PREFIX . str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), \strlen($src) + 1));
        foreach (FormWizardNames::oldNames($newName) as $oldName) {
            $renames[$oldName] = $newName;
        }
    }

    $rectorConfig->ruleWithConfiguration(RenameClassRector::class, $renames);
};
