<?php

declare(strict_types=1);

/*
 * Applies a recipe from docs/recipe/ to a project the way Symfony Flex does (FW-921): registers the bundles, copies
 * the files and appends the env block. The fresh-install job uses it because recipes-contrib still serves an older
 * recipe for the bundle, so Flex cannot apply the one under test.
 *
 * Usage: php apply-recipe.php <recipe-dir> <project-dir>
 */

[, $recipeDir, $projectDir] = (\is_array($_SERVER['argv'] ?? null) ? $_SERVER['argv'] : []) + [null, null, null];
if (! is_string($recipeDir) || ! is_string($projectDir) || ! is_file($recipeDir . '/manifest.json') || ! is_dir($projectDir)) {
    fwrite(\STDERR, "Usage: php apply-recipe.php <recipe-dir> <project-dir>\n");
    exit(1);
}

$manifest = json_decode((string) file_get_contents($recipeDir . '/manifest.json'), true, flags: \JSON_THROW_ON_ERROR);
if (! is_array($manifest)) {
    fwrite(\STDERR, "manifest.json is not an object\n");
    exit(1);
}

$bundlesFile = $projectDir . '/config/bundles.php';
$bundles = require $bundlesFile;
foreach ($manifest['bundles'] ?? [] as $class => $envs) {
    $bundles[$class] = array_fill_keys($envs, true);
}
$lines = array_map(
    static fn (int|string $class, array $envs): string => \sprintf(
        '    %s::class => [%s],',
        $class,
        implode(', ', array_map(static fn (string $env): string => \sprintf("'%s' => true", $env), array_keys($envs))),
    ),
    array_keys($bundles),
    $bundles,
);
file_put_contents($bundlesFile, "<?php\n\nreturn [\n" . implode("\n", $lines) . "\n];\n");

$placeholders = [
    '%CONFIG_DIR%' => 'config',
    '%SRC_DIR%' => 'src',
    '%PUBLIC_DIR%' => 'public',
];
foreach ($manifest['copy-from-recipe'] ?? [] as $source => $target) {
    $from = $recipeDir . '/' . rtrim($source, '/');
    $to = $projectDir . '/' . rtrim(strtr($target, $placeholders), '/');
    $files = is_dir($from)
        ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS))
        : [new SplFileInfo($from)];
    foreach ($files as $file) {
        $destination = is_dir($from) ? $to . substr($file->getPathname(), strlen($from)) : $to;
        if (! is_dir(dirname($destination))) {
            mkdir(dirname($destination), 0o777, true);
        }
        copy($file->getPathname(), $destination);
    }
}

$env = [];
foreach ($manifest['env'] ?? [] as $name => $value) {
    $env[] = str_starts_with($name, '#') ? '# ' . $value : $name . '=' . $value;
}
if ($env !== []) {
    $package = 'yiggle/form-wizard-bundle';
    file_put_contents($projectDir . '/.env', \sprintf("\n###> %s ###\n%s\n###< %s ###\n", $package, implode("\n", $env), $package), \FILE_APPEND);
}

echo "Recipe applied.\n";
