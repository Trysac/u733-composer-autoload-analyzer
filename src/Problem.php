<?php

declare(strict_types=1);

namespace Trysac\ComposerAutoloadAnalyzer;

/**
 * A single autoload problem found by the analyzer.
 */
final class Problem
{
    /**
     * Creates a problem found during analysis.
     *
     * @param string $type machine-readable problem type, e.g. "psr4-mismatch"
     * @param string $path the primary path related to the problem (relative, forward slashes)
     * @param string $message human-readable description
     * @param array<string, mixed> $details extra machine-readable details
     */
    public function __construct(
        public readonly string $type,
        public readonly string $path,
        public readonly string $message,
        public readonly array $details = [],
    ) {}
}
