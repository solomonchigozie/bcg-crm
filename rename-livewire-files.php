<?php

$root = __DIR__ . DIRECTORY_SEPARATOR . 'resources' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'components';

if (! is_dir($root)) {
    exit("Components directory not found: {$root}\n");
}

$renamed = 0;
$skipped = 0;
$errors = 0;

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator(
        $root,
        FilesystemIterator::SKIP_DOTS
    ),
    RecursiveIteratorIterator::SELF_FIRST
);

foreach ($iterator as $file) {
    if (! $file->isFile()) {
        continue;
    }

    $filename = $file->getFilename();

    /*
     * Livewire SFC files generated with the emoji look like:
     *
     * ⚡index.blade.php
     * ⚡create.blade.php
     * ⚡edit.blade.php
     */

    if (! str_starts_with($filename, '⚡')) {
        continue;
    }

    $newFilename = substr($filename, strlen('⚡'));

    if ($newFilename === '') {
        echo "SKIPPED: {$file->getPathname()}\n";
        $skipped++;
        continue;
    }

    $oldPath = $file->getPathname();
    $newPath = $file->getPath() . DIRECTORY_SEPARATOR . $newFilename;

    if (file_exists($newPath)) {
        echo "SKIPPED (target exists): {$oldPath}\n";
        $skipped++;
        continue;
    }

    if (rename($oldPath, $newPath)) {
        echo "RENAMED:\n";
        echo "  {$oldPath}\n";
        echo "  -> {$newPath}\n\n";

        $renamed++;
    } else {
        echo "ERROR: Could not rename {$oldPath}\n";
        $errors++;
    }
}

echo "\n";
echo "=====================================\n";
echo "Livewire filename conversion complete\n";
echo "=====================================\n";
echo "Renamed: {$renamed}\n";
echo "Skipped: {$skipped}\n";
echo "Errors:  {$errors}\n";
echo "=====================================\n";