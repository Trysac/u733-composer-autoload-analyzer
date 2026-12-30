<?php

declare(strict_types=1);

namespace Trysac\ComposerAutoloadAnalyzer;

/**
 * Immutable collection of problems found by the analyzer.
 */
final class Report
{
    /** @var list<Problem> */
    private array $problems;

    /**
     * Creates a report from the given problems, sorted deterministically.
     *
     * @param list<Problem> $problems
     */
    public function __construct(array $problems)
    {
        $sorted = $problems;
        usort(
            $sorted,
            static fn(Problem $a, Problem $b): int
            => [$a->type, $a->path, $a->message] <=> [$b->type, $b->path, $b->message]
        );
        $this->problems = $sorted;
    }

    /**
     * Returns the problems in their deterministic order.
     *
     * @return list<Problem>
     */
    public function problems(): array
    {
        return $this->problems;
    }

    /**
     * Serializes the report to deterministic JSON bytes.
     */
    public function toJson(): string
    {
        $data = array_map(static fn(Problem $p): array => [
            'type' => $p->type,
            'path' => $p->path,
            'message' => $p->message,
            'details' => (object) $p->details,
        ], $this->problems);

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }
}
