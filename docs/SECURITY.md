# Security

`composer-autoload-analyzer` reads local files only. It does not execute analyzed PHP code, load classes, access the network, or write files.

## Defended

- `composer.json` is checked for readability and limited to 1,000,000 bytes. Larger files throw `AutoloadConfigException` with code `composer-json-too-large`.
- Invalid JSON and malformed `autoload` shapes throw `AutoloadConfigException` with code `invalid-json`.
- A project root that is not a readable directory throws `project-root-not-dir`; a missing or unreadable `composer.json` throws `composer-json-not-readable`.
- PHP files larger than 5,000,000 bytes are skipped.
- PHP parse errors are ignored, so malformed PHP files do not stop the scan.
- Recursive scanning skips directories named `vendor` and `.git`.

## Not defended

- The analyzer is not a sandbox. It parses files with `nikic/php-parser`; a parser vulnerability is outside this tool's control.
- It does not limit the number of PHP files, total scan size, or directory depth. Very large trees can consume time and memory.
- It does not validate that the optional `$composerJsonPath` is inside `$projectRoot`.
- It does not redact paths, class names or messages from the report; `Report::toJson()` can expose them to anyone who receives the output.
- It does not detect or prevent malicious PHP syntax beyond ignoring parser errors.
