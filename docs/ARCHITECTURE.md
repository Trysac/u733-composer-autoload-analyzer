# Architecture

`Analyzer` orchestrates the scan. It resolves the project root, reads and size-checks `composer.json`, decodes the JSON, builds an `AutoloadMap`, validates the PSR-4 prefixes and directories, lists PHP files excluding directories named `vendor` and `.git`, parses declarations with `nikic/php-parser`, and compares each declaration against the configured PSR-4 prefixes and the other autoload rules. Problems are collected as `Problem` objects and returned in a `Report`. `AutoloadConfigException` carries a machine-readable error code for unusable configuration.

Key decisions:

- PSR-4 prefixes are tried from the longest to the shortest, as Composer does; the longest one gives the expected path.
- `autoload` and `autoload-dev` are merged, because Composer loads both for the root package.
- Classmap and exclusion patterns accept Composer's `*` and `**`; a file covered by `classmap` or `files` gives no PSR-4 problem.
- Case sensitivity is checked by comparing the expected relative path with the actual file path string, independent of the underlying filesystem.
- Classmap, files and exclude-from-classmap are respected during orphan detection.
- `Report` sorts problems by type, path and message; `Report::toJson()` emits pretty JSON with forward slashes and unescaped slashes and Unicode.
- PHP files larger than 5,000,000 bytes are skipped and parse errors are ignored.
