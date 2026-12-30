<?php

declare(strict_types=1);

namespace Trysac\ComposerAutoloadAnalyzer\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\ComposerAutoloadAnalyzer\Analyzer;
use Trysac\ComposerAutoloadAnalyzer\AutoloadConfigException;
use Trysac\ComposerAutoloadAnalyzer\Problem;

final class AnalyzerTest extends TestCase
{
    use ProjectFolder;

    private Analyzer $analyzer;

    protected function setUp(): void
    {
        $this->analyzer = new Analyzer();
    }

    public function testCorrectPsr4NoProblems(): void
    {
        $project = $this->makeProject(
            ['App\\' => 'src/'],
            ['src/Mail/Sender.php' => '<?php namespace App\\Mail; class Sender {}']
        );
        $report = $this->analyzer->analyze($project);
        self::assertSame([], $report->problems());
    }

    public function testPsr4Mismatch(): void
    {
        $project = $this->makeProject(
            ['App\\' => 'src/'],
            ['src/Mailer/Sender.php' => '<?php namespace App\\Mail; class Sender {}']
        );
        $report = $this->analyzer->analyze($project);
        $problems = $report->problems();
        self::assertCount(1, $problems);
        self::assertSame('psr4-mismatch', $problems[0]->type);
        self::assertSame('src/Mail/Sender.php', $problems[0]->details['expected_path'] ?? null);
        self::assertStringContainsString('App\\Mail\\Sender', $problems[0]->message);
    }

    public function testCaseMismatch(): void
    {
        $project = $this->makeProject(
            ['App\\' => 'src/'],
            ['src/mail/Sender.php' => '<?php namespace App\\Mail; class Sender {}']
        );
        $report = $this->analyzer->analyze($project);
        $problems = $report->problems();
        self::assertCount(1, $problems);
        self::assertSame('case-mismatch', $problems[0]->type);
        self::assertSame('src/Mail/Sender.php', $problems[0]->details['expected_path'] ?? null);
    }

    public function testDuplicateClass(): void
    {
        $project = $this->makeProject(
            [],
            [
                'a.php' => '<?php class Foo {}',
                'b.php' => '<?php class Foo {}',
            ]
        );
        $report = $this->analyzer->analyze($project);
        $problems = array_filter(
            $report->problems(),
            static fn(Problem $p): bool => $p->type === 'duplicate-class'
        );
        self::assertCount(1, $problems);
        $dup = array_values($problems)[0];
        $paths = $dup->details['paths'] ?? [];
        self::assertIsArray($paths);
        self::assertContains('a.php', $paths);
        self::assertContains('b.php', $paths);
    }

    public function testMultipleClasses(): void
    {
        $project = $this->makeProject(
            ['App\\' => 'src/'],
            ['src/Foo.php' => '<?php namespace App; class Foo {} class Bar {}']
        );
        $report = $this->analyzer->analyze($project);
        $problems = array_filter(
            $report->problems(),
            static fn(Problem $p): bool => $p->type === 'multiple-classes'
        );
        $multiple = array_values($problems);
        self::assertCount(1, $multiple);
        self::assertStringContainsString('multiple class', $multiple[0]->message);
    }

    public function testOrphan(): void
    {
        $project = $this->makeProject(
            [],
            ['src/Foo.php' => '<?php class Foo {}']
        );
        $report = $this->analyzer->analyze($project);
        $problems = $report->problems();
        self::assertCount(1, $problems);
        self::assertSame('orphan', $problems[0]->type);
        self::assertSame('src/Foo.php', $problems[0]->path);
    }

    public function testClassmapFilesExcludeRespected(): void
    {
        $project = $this->makeProject(
            [],
            [
                'src/InClassmap.php' => '<?php class InClassmap {}',
                'src/InFiles.php' => '<?php class InFiles {}',
                'src/Excluded.php' => '<?php class Excluded {}',
            ],
            [
                'classmap' => ['src/InClassmap.php', 'src/'],
                'files' => ['src/InFiles.php'],
                'exclude-from-classmap' => ['src/Excluded.php'],
            ]
        );
        $report = $this->analyzer->analyze($project);
        $problems = $report->problems();
        // InClassmap covered by classmap, InFiles covered by files, Excluded orphan
        $orphanTypes = array_filter($problems, static fn(Problem $p): bool => $p->type === 'orphan');
        self::assertCount(1, $orphanTypes);
        self::assertSame('src/Excluded.php', array_values($orphanTypes)[0]->path);
    }

    public function testMissingDirectory(): void
    {
        $project = $this->makeProject(
            ['App\\' => 'src/Old/'],
            []
        );
        $report = $this->analyzer->analyze($project);
        $problems = $report->problems();
        self::assertCount(1, $problems);
        self::assertSame('missing-directory', $problems[0]->type);
        self::assertSame('src/Old/', $problems[0]->path);
        self::assertSame('missing-directory src/Old/', $problems[0]->type . ' ' . $problems[0]->path);
    }

    public function testInvalidPrefix(): void
    {
        $project = $this->makeProject(
            ['App' => 'src/'],
            []
        );
        $report = $this->analyzer->analyze($project);
        $problems = $report->problems();
        self::assertCount(1, $problems);
        self::assertSame('invalid-prefix', $problems[0]->type);
        self::assertSame('App', $problems[0]->path);
    }

    public function testNestedPrefixLongestMatch(): void
    {
        $project = $this->makeProject(
            ['App\\' => 'src/', 'App\\Tests\\' => 'tests/'],
            [
                'src/Foo.php' => '<?php namespace App; class Foo {}',
                'tests/FooTest.php' => '<?php namespace App\\Tests; class FooTest {}',
            ]
        );
        $report = $this->analyzer->analyze($project);
        self::assertSame([], $report->problems());
    }

    public function testReportToJsonIdenticalBytes(): void
    {
        $project = $this->makeProject(
            ['App\\' => 'src/'],
            [
                'src/Foo.php' => '<?php namespace App; class Foo {}',
                'src/Mailer/Sender.php' => '<?php namespace App\\Mail; class Sender {}',
            ]
        );
        $report1 = $this->analyzer->analyze($project);
        $report2 = $this->analyzer->analyze($project);
        self::assertSame($report1->toJson(), $report2->toJson(), 'two runs give identical JSON bytes');
    }

    public function testRawComposerJsonWithEscapedPsr4Prefix(): void
    {
        $composerJson = <<<'JSON'
            {
                "autoload": {
                    "psr-4": {
                        "App\\": "src/"
                    }
                }
            }
            JSON;
        $project = $this->writeProject([], [
            'composer.json' => $composerJson,
            'src/Mail/Sender.php' => '<?php namespace App\\Mail; class Sender {}',
        ]);
        $report = $this->analyzer->analyze($project);
        self::assertSame([], $report->problems());
    }

    /**
     * Every class without a problem must load through a real PSR-4 loader; the misplaced ones must not.
     */
    public function testReportAgreesWithARealPsr4Loader(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $root = "App{$suffix}";
        $project = $this->makeProject(
            ["{$root}\\" => 'src/', "{$root}\\Tests\\" => 'tests/'],
            [
                'src/Mail/Good.php' => "<?php namespace {$root}\\Mail; class Good {}",
                'src/Tests/Fallback.php' => "<?php namespace {$root}\\Tests; class Fallback {}",
                'tests/Unit/GoodTest.php' => "<?php namespace {$root}\\Tests\\Unit; class GoodTest {}",
                'src/Mailer/Sender.php' => "<?php namespace {$root}\\Mail; class Sender {}",
            ]
        );
        $problems = $this->analyzer->analyze($project)->problems();
        self::assertSame(['src/Mailer/Sender.php'], array_map(static fn(Problem $p): string => $p->path, $problems));

        $load = static function (string $class) use ($project, $root): void {
            foreach (["{$root}\\Tests\\" => 'tests', "{$root}\\" => 'src'] as $prefix => $dir) {
                $file = $project . '/' . $dir . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                if (str_starts_with($class, $prefix) && is_file($file)) {
                    require_once $file;
                    return;
                }
            }
        };
        spl_autoload_register($load);
        try {
            self::assertTrue(class_exists("{$root}\\Mail\\Good"));
            self::assertTrue(class_exists("{$root}\\Tests\\Fallback"));
            self::assertTrue(class_exists("{$root}\\Tests\\Unit\\GoodTest"));
            self::assertFalse(class_exists("{$root}\\Mail\\Sender"));
        } finally {
            spl_autoload_unregister($load);
        }
    }

    public function testLongestPrefixGivesTheExpectedPath(): void
    {
        $project = $this->makeProject(
            ['App\\' => 'src/', 'App\\Tests\\' => 'tests/'],
            [
                'src/Wrong/FooTest.php' => '<?php namespace App\\Tests; class FooTest {}',
                'tests/GoodTest.php' => '<?php namespace App\\Tests; class GoodTest {}',
            ]
        );
        $problems = $this->analyzer->analyze($project)->problems();
        self::assertCount(1, $problems);
        self::assertSame('psr4-mismatch', $problems[0]->type);
        self::assertSame(['expected_path' => 'tests/FooTest.php'], $problems[0]->details);
    }

    public function testAutoloadDevIsReadToo(): void
    {
        $project = $this->writeProject(
            [
                'autoload' => ['psr-4' => ['App\\' => 'src/']],
                'autoload-dev' => ['psr-4' => ['App\\Tests\\' => 'tests/']],
            ],
            ['tests/FooTest.php' => '<?php namespace App\\Tests; class FooTest {}']
        );
        self::assertSame([], $this->analyzer->analyze($project)->problems());
    }

    public function testRootAndDotDirectoriesAndTheEmptyPrefix(): void
    {
        foreach (['', '.', './'] as $root) {
            $project = $this->makeProject(['App\\' => $root], ['Mail/Sender.php' => '<?php namespace App\\Mail; class Sender {}']);
            self::assertSame([], $this->analyzer->analyze($project)->problems());
        }
        $project = $this->makeProject(['' => './src'], ['src/Mail/Sender.php' => '<?php namespace Mail; class Sender {}']);
        self::assertSame([], $this->analyzer->analyze($project)->problems());
    }

    public function testNestedDirectoriesOfOnePrefix(): void
    {
        $project = $this->makeProject(
            ['App\\' => ['src/', 'src/generated/']],
            ['src/generated/Foo.php' => '<?php namespace App; class Foo {}']
        );
        self::assertSame([], $this->analyzer->analyze($project)->problems());
    }

    public function testAClassmapCoversAFileThatBreaksPsr4(): void
    {
        $project = $this->makeProject(
            ['App\\' => 'src/'],
            ['src/legacy/all.php' => '<?php namespace App; class One {} class Two {}'],
            ['classmap' => ['src/legacy/']]
        );
        self::assertSame([], $this->analyzer->analyze($project)->problems());
    }

    public function testClassmapAndExclusionWildcards(): void
    {
        $project = $this->makeProject(
            [],
            [
                'modules/a/lib/A.php' => '<?php class A {}',
                'modules/a/lib/Tests/ATest.php' => '<?php class ATest {}',
                'modules/a/deep/lib/B.php' => '<?php class B {}',
            ],
            ['classmap' => ['modules/*/lib'], 'exclude-from-classmap' => ['**/Tests/']]
        );
        $problems = $this->analyzer->analyze($project)->problems();
        self::assertSame(
            ['orphan modules/a/deep/lib/B.php', 'orphan modules/a/lib/Tests/ATest.php'],
            array_map(static fn(Problem $p): string => $p->type . ' ' . $p->path, $problems)
        );
    }

    public function testTheSameClassTwiceInOneFileIsNotADuplicate(): void
    {
        $project = $this->makeProject(
            ['App\\' => 'src/'],
            ['src/Foo.php' => '<?php namespace App; if (PHP_VERSION_ID > 90000) { class Foo {} } else { class Foo {} }']
        );
        self::assertSame([], $this->analyzer->analyze($project)->problems());
    }

    public function testReadmeExampleRunsAsWritten(): void
    {
        $readme = (string) file_get_contents(__DIR__ . '/../README.md');
        self::assertSame(1, preg_match('/```php\R(.*?)```/s', $readme, $code));
        self::assertSame(1, preg_match('/```json\R(.*?)```/s', $readme, $expected));
        $project = $this->makeProject(
            ['App\\' => 'src/'],
            [
                'src/Mailer/Sender.php' => '<?php namespace App\\Mail; class Sender {}',
                'example.php' => "<?php\n" . $code[1],
            ]
        );
        ob_start();
        try {
            require $project . '/example.php';
        } finally {
            $output = (string) ob_get_clean();
        }
        self::assertSame(str_replace("\r\n", "\n", trim($expected[1])), trim($output));
    }

    public function testInvalidComposerJsonThrows(): void
    {
        $project = $this->makeProject([], []);
        file_put_contents($project . '/composer.json', '{invalid');
        $this->expectException(AutoloadConfigException::class);
        $this->expectExceptionMessage('Invalid JSON');
        $this->analyzer->analyze($project);
    }

    /**
     * @param array<string, string|list<string>> $psr4
     * @param array<string, string> $files
     * @param array<string, mixed> $extraAutoload
     */
    private function makeProject(array $psr4, array $files, array $extraAutoload = []): string
    {
        return $this->writeProject(['autoload' => ['psr-4' => $psr4] + $extraAutoload], $files);
    }
}
