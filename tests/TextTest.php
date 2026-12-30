<?php

declare(strict_types=1);

namespace Trysac\ComposerAutoloadAnalyzer\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\ComposerAutoloadAnalyzer\Report;

final class TextTest extends TestCase
{
    public function testEmptyReportSerializesToEmptyJsonArray(): void
    {
        $report = new Report([]);
        self::assertSame([], $report->problems());
        self::assertSame('[]', $report->toJson());
    }
}
