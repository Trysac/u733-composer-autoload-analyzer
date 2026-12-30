<?php

declare(strict_types=1);

namespace Trysac\ComposerAutoloadAnalyzer\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\ComposerAutoloadAnalyzer\Analyzer;

final class FixtureDetectionTest extends TestCase
{
    use ProjectFolder;

    /**
     * The 8 fixture files sit in the wrong folder, so each class found gives one mismatch and nothing else appears.
     */
    public function testFixtureCases(): void
    {
        $files = [
            'src/wrong/strings.php' => "<?php namespace App; \$text = 'class Hidden {}'; echo Foo::class; // class Commented {}",
        ];
        $fixtures = glob(__DIR__ . '/fixtures/autoload_cases/*.php');
        self::assertIsArray($fixtures);
        self::assertCount(8, $fixtures);
        foreach ($fixtures as $fixture) {
            $files['src/wrong/' . basename($fixture)] = (string) file_get_contents($fixture);
        }
        $project = $this->writeProject(['autoload' => ['psr-4' => ['App\\' => 'src/']]], $files);

        $found = [];
        foreach (new Analyzer()->analyze($project)->problems() as $problem) {
            if ($problem->type === 'psr4-mismatch') {
                $found[] = [$problem->path, $problem->details['expected_path'] ?? null];
                continue;
            }
            self::assertSame(['multiple-classes', 'src/wrong/trait.php'], [$problem->type, $problem->path]);
        }
        self::assertSame(
            [
                ['src/wrong/abstract_class.php', 'src/AbstractClass.php'],
                ['src/wrong/enum.php', 'src/MyEnum.php'],
                ['src/wrong/final_class.php', 'src/FinalClass.php'],
                ['src/wrong/interface.php', 'src/MyInterface.php'],
                ['src/wrong/readonly_class.php', 'src/ReadonlyClass.php'],
                ['src/wrong/trait.php', 'src/MyTrait.php'],
                ['src/wrong/trait.php', 'src/MyTraitUser.php'],
            ],
            $found
        );
    }
}
