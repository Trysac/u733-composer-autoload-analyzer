<?php

declare(strict_types=1);

namespace Trysac\ComposerAutoloadAnalyzer\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\ComposerAutoloadAnalyzer\AutoloadConfigException;

final class AutoloadConfigExceptionTest extends TestCase
{
    public function testErrorCode(): void
    {
        $e = new AutoloadConfigException('msg', 'my-code');
        self::assertSame('my-code', $e->getErrorCode());
        self::assertSame('msg', $e->getMessage());
        self::assertSame(0, $e->getCode());
    }
}
