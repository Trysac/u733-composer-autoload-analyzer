# Testing

Run all tests:

```bash
php vendor/bin/phpunit
```

Coverage:

```bash
php scripts/check.php tests
```

Test files:

- `tests/AnalyzerTest.php` — real projects in a temporary folder for each problem type, prefix order and fallback, `autoload-dev`, root and nested directories, classmap wildcards, deterministic `Report::toJson()`, agreement with a real PSR-4 loader, the README example, and `AutoloadConfigException` on invalid JSON.
- `tests/ProjectFolder.php` — writes those projects and deletes them after each test.
- `tests/AutoloadMapTest.php` — normalization of `psr-4`, `classmap`, `files` and `exclude-from-classmap`, and an exception on invalid `psr-4`.
- `tests/AutoloadConfigExceptionTest.php` — `getErrorCode()`, message and exception code.
- `tests/ProblemReportTest.php` — `Problem` properties, `Report` sorting and deterministic JSON.
- `tests/TextTest.php` — an empty `Report::toJson()` returns `[]`.
- `tests/FixtureDetectionTest.php` — copies the 8 files of `tests/fixtures/autoload_cases/` into the wrong folder and checks the exact list of problems. `Foo::class`, an anonymous class, and the word class in a string or comment give none.

Tests run locally against temporary directories and do not use the network or a remote service. No property-based tests exist.
