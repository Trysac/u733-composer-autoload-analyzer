# Use nikic/php-parser for declaration extraction

Status: accepted (generated, pending human review)

## Context

We need to reliably find class, interface, trait, and enum declarations while ignoring false positives like `Foo::class` and anonymous classes.

## Decision

Use the mature `nikic/php-parser` library to parse PHP files and walk the AST, extracting top-level declarations with proper namespace resolution.

## Consequences

The analyzer can handle PHP syntax accurately and avoids hand-written parsing bugs. It adds a runtime dependency.
