# composer-autoload-analyzer

Finds classes that Composer cannot load: PSR-4 paths that do not match, orphan files, duplicated classes and case differences.

[![CI](https://github.com/Trysac/u733-composer-autoload-analyzer/actions/workflows/ci.yml/badge.svg)](https://github.com/Trysac/u733-composer-autoload-analyzer/actions/workflows/ci.yml)

## Installation

This package is not published on Packagist. Install it from the repository:

```bash
composer config repositories.trysac vcs https://github.com/Trysac/u733-composer-autoload-analyzer.git
composer require --dev trysac/u733-composer-autoload-analyzer:dev-main
```

## Usage

```php
use Trysac\ComposerAutoloadAnalyzer\Analyzer;

$analyzer = new Analyzer();
$report = $analyzer->analyze(__DIR__);
echo $report->toJson();
```

In a project that maps `App\` to `src/` and keeps `App\Mail\Sender` in `src/Mailer/Sender.php`, it prints:

```json
[
    {
        "type": "psr4-mismatch",
        "path": "src/Mailer/Sender.php",
        "message": "Class \"App\\Mail\\Sender\" does not match PSR-4 path. Expected \"src/Mail/Sender.php\".",
        "details": {
            "expected_path": "src/Mail/Sender.php"
        }
    }
]
```

## Public API

- `Analyzer::analyze(string $projectRoot, ?string $composerJsonPath = null): Report` scans `$projectRoot`. If `$composerJsonPath` is omitted it reads `$projectRoot/composer.json`.
- `AutoloadMap::fromComposerJson(array $composerJson, string $projectRoot): AutoloadMap` builds one normalized map from `autoload` and `autoload-dev`. Public properties: `psr4`, `classmap`, `files`, `excludeFromClassmap`.
- `Report::problems(): array` returns `Problem` objects sorted by type, path and message. `Report::toJson(): string` returns pretty JSON with forward-slash paths and unescaped slashes and Unicode.
- `Problem` exposes `type`, `path`, `message` and `details`.

`analyze()` throws `AutoloadConfigException` with `getErrorCode()` one of `invalid-json`, `project-root-not-dir`, `composer-json-not-readable`, `composer-json-too-large` when the project root or `composer.json` cannot be used. Invalid `autoload` shapes also throw `invalid-json`.

Problem `type` values: `psr4-mismatch`, `case-mismatch`, `duplicate-class`, `multiple-classes`, `orphan`, `missing-directory`, `invalid-prefix`. Mismatch and case problems include `details['expected_path']`; duplicate problems include `details['paths']`.

Limits: `composer.json` must be at most 1,000,000 bytes. PHP files larger than 5,000,000 bytes are skipped. Directories named `vendor` and `.git` are not scanned. PHP parse errors are ignored. A class that `classmap` or `files` covers is loadable, so it gives no PSR-4 problem. `psr-0` rules are not read: a class that only `psr-0` covers is reported as `orphan`. Absolute autoload paths and paths outside the project are not supported. The analyzer does not execute PHP files and has no command-line interface.

## How to verify

```bash
composer install
php scripts/check.php
```

## Threat model

See [docs/SECURITY.md](docs/SECURITY.md).
