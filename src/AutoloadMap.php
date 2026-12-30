<?php

declare(strict_types=1);

namespace Trysac\ComposerAutoloadAnalyzer;

/**
 * Immutable representation of the `autoload` and `autoload-dev` sections of a composer.json file.
 */
final class AutoloadMap
{
    /**
     * PSR-4 prefixes mapped to their normalized directories.
     *
     * @var array<string, list<string>>
     */
    public readonly array $psr4;

    /**
     * Paths scanned by the classmap autoloader.
     *
     * @var list<string>
     */
    public readonly array $classmap;

    /**
     * Files always included by the autoloader.
     *
     * @var list<string>
     */
    public readonly array $files;

    /**
     * Paths excluded from the classmap scan.
     *
     * @var list<string>
     */
    public readonly array $excludeFromClassmap;

    /**
     * Creates a map from already normalized autoload values.
     *
     * @param array<string, list<string>> $psr4
     * @param list<string> $classmap
     * @param list<string> $files
     * @param list<string> $excludeFromClassmap
     */
    public function __construct(array $psr4, array $classmap, array $files, array $excludeFromClassmap)
    {
        $this->psr4 = $psr4;
        $this->classmap = $classmap;
        $this->files = $files;
        $this->excludeFromClassmap = $excludeFromClassmap;
    }

    /**
     * Builds a map from the decoded composer.json contents.
     *
     * @param array<mixed, mixed> $composerJson
     */
    public static function fromComposerJson(array $composerJson, string $projectRoot): self
    {
        $psr4 = [];
        $classmap = [];
        $files = [];
        $exclude = [];
        foreach (['autoload', 'autoload-dev'] as $key) {
            $section = $composerJson[$key] ?? [];
            if (!is_array($section)) {
                throw new AutoloadConfigException(sprintf('The "%s" key must be an object.', $key), AutoloadConfigException::CODE_INVALID_JSON);
            }
            foreach (self::normalizePrefixMapping($section['psr-4'] ?? []) as $prefix => $dirs) {
                $psr4[$prefix] = array_values(array_unique([...($psr4[$prefix] ?? []), ...$dirs]));
            }
            $classmap = [...$classmap, ...self::normalizePathList($section['classmap'] ?? [])];
            $files = [...$files, ...self::normalizePathList($section['files'] ?? [])];
            $exclude = [...$exclude, ...self::normalizePathList($section['exclude-from-classmap'] ?? [])];
        }

        return new self($psr4, $classmap, $files, $exclude);
    }

    /**
     * @return array<string, list<string>>
     */
    private static function normalizePrefixMapping(mixed $value): array
    {
        if ($value === []) {
            return [];
        }
        if (!is_array($value)) {
            throw new AutoloadConfigException('The "psr-4" key must be an object.', AutoloadConfigException::CODE_INVALID_JSON);
        }
        $result = [];
        foreach ($value as $prefix => $dirs) {
            if (!is_string($prefix)) {
                throw new AutoloadConfigException('PSR-4 prefixes must be strings.', AutoloadConfigException::CODE_INVALID_JSON);
            }
            $dirList = is_array($dirs) ? array_values($dirs) : [$dirs];
            $normalized = [];
            foreach ($dirList as $dir) {
                if (!is_string($dir)) {
                    throw new AutoloadConfigException('PSR-4 directories must be strings.', AutoloadConfigException::CODE_INVALID_JSON);
                }
                $normalized[] = self::normalizeRelativePath($dir);
            }
            $result[$prefix] = $normalized;
        }
        return $result;
    }

    /**
     * @return list<string>
     */
    private static function normalizePathList(mixed $value): array
    {
        if ($value === []) {
            return [];
        }
        $list = is_array($value) ? array_values($value) : [$value];
        $result = [];
        foreach ($list as $path) {
            if (!is_string($path) || $path === '') {
                throw new AutoloadConfigException('Autoload paths must be non-empty strings.', AutoloadConfigException::CODE_INVALID_JSON);
            }
            $result[] = self::normalizeRelativePath($path);
        }
        return $result;
    }

    /**
     * Writes a path as Composer resolves it from the project root: forward slashes, no `.` parts, `..` applied.
     * The root itself is the empty string.
     */
    private static function normalizeRelativePath(string $path): string
    {
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $path)) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..' && $parts !== [] && end($parts) !== '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }
        return implode('/', $parts);
    }
}
