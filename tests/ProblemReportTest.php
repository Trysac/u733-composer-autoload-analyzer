<?php

declare(strict_types=1);

namespace Trysac\ComposerAutoloadAnalyzer\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\ComposerAutoloadAnalyzer\Problem;
use Trysac\ComposerAutoloadAnalyzer\Report;

final class ProblemReportTest extends TestCase
{
    public function testProblemProperties(): void
    {
        $problem = new Problem('type', 'path', 'message', ['key' => 'value']);
        self::assertSame('type', $problem->type);
        self::assertSame('path', $problem->path);
        self::assertSame('message', $problem->message);
        self::assertSame(['key' => 'value'], $problem->details);
    }

    public function testReportSortsAndJsonDeterministic(): void
    {
        $p1 = new Problem('b', 'b', 'b');
        $p2 = new Problem('a', 'a', 'a');
        $p3 = new Problem('a', 'a', 'c');
        $report = new Report([$p1, $p2, $p3]);
        $problems = $report->problems();
        self::assertCount(3, $problems);
        self::assertSame(
            ['a', 'a', 'b'],
            array_map(static fn(Problem $p): string => $p->type, $problems)
        );
        self::assertSame(
            ['a', 'a', 'b'],
            array_map(static fn(Problem $p): string => $p->path, $problems)
        );
        self::assertSame(
            ['a', 'c', 'b'],
            array_map(static fn(Problem $p): string => $p->message, $problems)
        );

        $json1 = $report->toJson();
        $report2 = new Report([$p3, $p1, $p2]);
        self::assertSame($json1, $report2->toJson());
    }
}
