<?php

declare(strict_types=1);

namespace Trysac\ComposerAutoloadAnalyzer;

use PhpParser\Error;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

/**
 * Scans a Composer project and reports classes that cannot be autoloaded.
 */
final class Analyzer
{
    private const MAX_COMPOSER_JSON_BYTES = 1_000_000;
    private const MAX_PHP_FILE_BYTES = 5_000_000;

    private \PhpParser\Parser $parser;

    /**
     * Creates an analyzer backed by the newest supported PHP parser.
     */
    public function __construct()
    {
        $this->parser = new ParserFactory()->createForNewestSupportedVersion();
    }

    /**
     * Analyzes a project and returns the report of all autoload problems.
     */
    public function analyze(string $projectRoot, ?string $composerJsonPath = null): Report
    {
        $projectRoot = realpath($projectRoot);
        if ($projectRoot === false || !is_dir($projectRoot)) {
            throw new AutoloadConfigException('Project root is not a readable directory.', AutoloadConfigException::CODE_PROJECT_ROOT_NOT_DIR);
        }

        $composerJsonPath ??= $projectRoot . '/composer.json';
        if (!is_file($composerJsonPath) || !is_readable($composerJsonPath)) {
            throw new AutoloadConfigException('composer.json is not readable.', AutoloadConfigException::CODE_COMPOSER_JSON_NOT_READABLE);
        }

        $fileSize = filesize($composerJsonPath);
        if ($fileSize === false || $fileSize > self::MAX_COMPOSER_JSON_BYTES) {
            throw new AutoloadConfigException('composer.json exceeds the maximum allowed size.', AutoloadConfigException::CODE_COMPOSER_JSON_TOO_LARGE);
        }

        $json = file_get_contents($composerJsonPath);
        if ($json === false) {
            throw new AutoloadConfigException('Failed to read composer.json.', AutoloadConfigException::CODE_COMPOSER_JSON_NOT_READABLE);
        }

        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new AutoloadConfigException('Invalid JSON in composer.json: ' . $e->getMessage(), AutoloadConfigException::CODE_INVALID_JSON, $e);
        }

        if (!is_array($data)) {
            throw new AutoloadConfigException('composer.json must contain a JSON object.', AutoloadConfigException::CODE_INVALID_JSON);
        }

        $autoloadMap = AutoloadMap::fromComposerJson($data, $projectRoot);
        $problems = $this->validateAutoloadConfig($autoloadMap, $projectRoot);
        $problems = array_merge($problems, $this->analyzeFiles($projectRoot, $autoloadMap));

        return new Report($problems);
    }

    /**
     * @return list<Problem>
     */
    private function validateAutoloadConfig(AutoloadMap $map, string $projectRoot): array
    {
        $problems = [];
        foreach ($map->psr4 as $prefix => $dirs) {
            if ($prefix !== '' && !str_ends_with($prefix, '\\')) {
                $problems[] = new Problem(
                    'invalid-prefix',
                    $prefix,
                    sprintf('PSR-4 prefix "%s" must end with a backslash.', $prefix)
                );
            }
            foreach ($dirs as $dir) {
                $absolute = $this->joinAbsolute($projectRoot, $dir);
                if (!is_dir($absolute)) {
                    $displayDir = $dir . '/';
                    $problems[] = new Problem(
                        'missing-directory',
                        $displayDir,
                        sprintf('PSR-4 directory "%s" does not exist.', $dir)
                    );
                }
            }
        }
        return $problems;
    }

    /**
     * @return list<Problem>
     */
    private function analyzeFiles(string $projectRoot, AutoloadMap $map): array
    {
        $phpFiles = $this->listPhpFiles($projectRoot);

        $classesByFile = [];
        $classToFiles = [];
        foreach ($phpFiles as $file) {
            $classes = $this->extractDeclarations($file['absolute']);
            if ($classes === []) {
                continue;
            }
            $classesByFile[$file['relative']] = $classes;
            foreach ($classes as $fqcn) {
                $classToFiles[$fqcn][] = $file['relative'];
            }
        }

        $problems = [];

        // duplicate classes
        foreach ($classToFiles as $fqcn => $paths) {
            if (count($paths) > 1) {
                sort($paths, SORT_STRING);
                $details = ['paths' => $paths];
                $problems[] = new Problem(
                    'duplicate-class',
                    $paths[0],
                    sprintf('Class "%s" is declared in multiple files: %s.', $fqcn, implode(', ', $paths)),
                    $details
                );
            }
        }

        // per-file analysis
        foreach ($classesByFile as $relativePath => $classes) {
            $relativePath = (string) $relativePath;
            if ($this->isCoveredByOtherAutoload($relativePath, $map)) {
                continue;
            }
            if (count($classes) > 1 && $this->isFileInAnyPsr4Directory($relativePath, $map->psr4)) {
                $problems[] = new Problem(
                    'multiple-classes',
                    $relativePath,
                    sprintf('File contains multiple classes (%s), but PSR-4 requires one class per file.', implode(', ', $classes))
                );
            }
            foreach ($classes as $fqcn) {
                $problem = $this->checkPsr4($relativePath, $fqcn, $map->psr4);
                if ($problem !== null) {
                    $problems[] = $problem;
                }
            }
        }

        return $problems;
    }

    /**
     * Compares one class with every PSR-4 rule that matches it. Composer tries the longest prefix first and then
     * the shorter ones, so a file found through any of them is loadable; the longest one gives the expected path.
     *
     * @param array<string, list<string>> $psr4
     */
    private function checkPsr4(string $relativePath, string $fqcn, array $psr4): ?Problem
    {
        $candidates = $this->candidatePaths($relativePath, $fqcn, $psr4);
        if (in_array($relativePath, $candidates, true)) {
            return null;
        }
        foreach ($candidates as $expected) {
            if (strcasecmp($relativePath, $expected) === 0) {
                return new Problem(
                    'case-mismatch',
                    $relativePath,
                    sprintf('Class "%s" should be in file "%s" but the actual path has different case.', $fqcn, $expected),
                    ['expected_path' => $expected]
                );
            }
        }
        if ($candidates !== [] && $this->isFileInAnyPsr4Directory($relativePath, $psr4)) {
            return new Problem(
                'psr4-mismatch',
                $relativePath,
                sprintf('Class "%s" does not match PSR-4 path. Expected "%s".', $fqcn, $candidates[0]),
                ['expected_path' => $candidates[0]]
            );
        }
        return new Problem(
            'orphan',
            $relativePath,
            sprintf('File contains class "%s" but is not covered by any autoload rule.', $fqcn)
        );
    }

    /**
     * Lists the paths where Composer looks for a class: longest prefix first and, inside one prefix, the
     * directory that already holds the file first.
     *
     * @param array<string, list<string>> $psr4
     * @return list<string>
     */
    private function candidatePaths(string $relativePath, string $fqcn, array $psr4): array
    {
        $rules = [];
        foreach ($psr4 as $prefix => $dirs) {
            $namespace = $prefix === '' ? '' : rtrim($prefix, '\\') . '\\';
            if (str_starts_with($fqcn, $namespace)) {
                $rules[] = [$namespace, $dirs];
            }
        }
        usort($rules, static fn(array $a, array $b): int => strlen($b[0]) <=> strlen($a[0]));

        $paths = [];
        foreach ($rules as [$namespace, $dirs]) {
            $file = str_replace('\\', '/', substr($fqcn, strlen($namespace))) . '.php';
            usort(
                $dirs,
                fn(string $a, string $b): int
                => $this->isPathUnderDirectory($relativePath, $b) <=> $this->isPathUnderDirectory($relativePath, $a)
            );
            foreach ($dirs as $dir) {
                $paths[] = $dir === '' ? $file : $dir . '/' . $file;
            }
        }
        return $paths;
    }

    /**
     * @return list<array{relative: string, absolute: string}>
     */
    private function listPhpFiles(string $projectRoot): array
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($projectRoot, \FilesystemIterator::SKIP_DOTS),
                static function (\SplFileInfo $file): bool {
                    $name = $file->getFilename();
                    if ($file->isDir()) {
                        return $name !== 'vendor' && $name !== '.git';
                    }
                    return strtolower($file->getExtension()) === 'php';
                }
            )
        );
        $files = [];
        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            $absolute = $file->getPathname();
            $relative = $this->makeRelativePath($projectRoot, $absolute);
            $files[] = ['relative' => $relative, 'absolute' => $absolute];
        }
        return $files;
    }

    /**
     * Returns the full names of the classes, interfaces, traits and enums that a file declares, without repeats.
     *
     * @return list<string>
     */
    private function extractDeclarations(string $file): array
    {
        $fileSize = filesize($file);
        if ($fileSize === false || $fileSize > self::MAX_PHP_FILE_BYTES) {
            return [];
        }
        $code = file_get_contents($file);
        if ($code === false) {
            return [];
        }

        try {
            $statements = new NodeTraverser(new NameResolver())->traverse($this->parser->parse($code) ?? []);
        } catch (Error) {
            // Ignore parse errors; the analyser focuses on valid PHP files.
            return [];
        }
        $names = [];
        foreach (new NodeFinder()->findInstanceOf($statements, ClassLike::class) as $declaration) {
            // An anonymous class has no name.
            if ($declaration->namespacedName !== null) {
                $names[] = $declaration->namespacedName->toString();
            }
        }
        return array_values(array_unique($names));
    }

    /**
     * @param array<string, list<string>> $psr4
     */
    private function isFileInAnyPsr4Directory(string $relativePath, array $psr4): bool
    {
        foreach ($psr4 as $dirs) {
            foreach ($dirs as $dir) {
                if ($this->isPathUnderDirectory($relativePath, $dir)) {
                    return true;
                }
            }
        }
        return false;
    }

    private function isPathUnderDirectory(string $path, string $dir): bool
    {
        return $dir === '' || str_starts_with($path, $dir . '/');
    }

    private function isCoveredByOtherAutoload(string $relativePath, AutoloadMap $map): bool
    {
        if (in_array($relativePath, $map->files, true)) {
            return true;
        }
        return $this->matchesAnyPattern($relativePath, $map->classmap)
            && !$this->matchesAnyPattern($relativePath, $map->excludeFromClassmap);
    }

    /**
     * Matches a path, or one of its parent directories, with Composer's wildcards: `*` stays inside one directory
     * and `**` crosses directories.
     *
     * @param list<string> $patterns
     */
    private function matchesAnyPattern(string $path, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            $regex = strtr(preg_quote($pattern, '~'), ['\\*\\*' => '.+?', '\\*' => '[^/]+?']);
            if ($pattern === '' || preg_match('~^' . $regex . '($|/)~', $path) === 1) {
                return true;
            }
        }
        return false;
    }

    private function makeRelativePath(string $base, string $absolute): string
    {
        $base = rtrim(str_replace('\\', '/', $base), '/');
        $absolute = str_replace('\\', '/', $absolute);
        if (str_starts_with($absolute, $base . '/')) {
            return substr($absolute, strlen($base) + 1);
        }
        return ltrim(substr($absolute, strlen($base)), '/');
    }

    private function joinAbsolute(string $base, string $relative): string
    {
        $base = rtrim($base, DIRECTORY_SEPARATOR);
        $relative = str_replace('/', DIRECTORY_SEPARATOR, $relative);
        return $base . DIRECTORY_SEPARATOR . ltrim($relative, DIRECTORY_SEPARATOR);
    }
}
