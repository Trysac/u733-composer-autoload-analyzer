<?php

declare(strict_types=1);

namespace Trysac\ComposerAutoloadAnalyzer\Tests;

use PHPUnit\Framework\Attributes\After;

/**
 * Writes real projects in the temporary folder and deletes them after each test.
 */
trait ProjectFolder
{
    /** @var list<string> */
    private array $projects = [];

    /**
     * @param array<string, mixed> $composer
     * @param array<string, string> $files
     */
    private function writeProject(array $composer, array $files): string
    {
        $root = sys_get_temp_dir() . '/caa_' . bin2hex(random_bytes(6));
        mkdir($root . '/src', 0o777, true);
        $this->projects[] = $root;
        $files['composer.json'] ??= json_encode($composer, JSON_THROW_ON_ERROR);
        foreach ($files as $path => $content) {
            $directory = dirname($root . '/' . $path);
            if (!is_dir($directory)) {
                mkdir($directory, 0o777, true);
            }
            file_put_contents($root . '/' . $path, $content);
        }
        return $root;
    }

    #[After]
    protected function deleteProjects(): void
    {
        foreach ($this->projects as $root) {
            $entries = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($entries as $entry) {
                assert($entry instanceof \SplFileInfo);
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
            rmdir($root);
        }
        $this->projects = [];
    }
}
