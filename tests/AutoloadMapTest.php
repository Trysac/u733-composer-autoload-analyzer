<?php

declare(strict_types=1);

namespace Trysac\ComposerAutoloadAnalyzer\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\ComposerAutoloadAnalyzer\AutoloadConfigException;
use Trysac\ComposerAutoloadAnalyzer\AutoloadMap;

final class AutoloadMapTest extends TestCase
{
    public function testFromComposerJsonNormalizes(): void
    {
        $composer = [
            'autoload' => [
                'psr-4' => [
                    'App\\' => 'src/',
                    'Other\\' => ['lib', 'more'],
                ],
                'classmap' => ['src/legacy.php', 'src/LegacyDir'],
                'files' => 'src/bootstrap.php',
                'exclude-from-classmap' => ['src/LegacyDir/Old'],
            ],
        ];
        $map = AutoloadMap::fromComposerJson($composer, '/tmp');
        self::assertSame(['App\\' => ['src'], 'Other\\' => ['lib', 'more']], $map->psr4);
        self::assertSame(['src/legacy.php', 'src/LegacyDir'], $map->classmap);
        self::assertSame(['src/bootstrap.php'], $map->files);
        self::assertSame(['src/LegacyDir/Old'], $map->excludeFromClassmap);
    }

    public function testInvalidAutoloadThrows(): void
    {
        $this->expectException(AutoloadConfigException::class);
        AutoloadMap::fromComposerJson(['autoload' => ['psr-4' => 'invalid']], '/tmp');
    }
}
