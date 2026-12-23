<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
$exitCode = 0;
$checked = 0;

foreach ($iterator as $file) {
    if (!$file instanceof SplFileInfo || !$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }

    $path = $file->getPathname();
    if (
        str_contains($path, DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)
        || str_contains($path, DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR)
    ) {
        continue;
    }

    $checked++;
    passthru(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($path), $code);
    if ($code !== 0) {
        $exitCode = $code;
    }
}

echo "Checked {$checked} PHP files.\n";
exit($exitCode);
