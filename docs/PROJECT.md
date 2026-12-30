# Project

`composer-autoload-analyzer` is a PHP library that compares the `autoload` section of a project's `composer.json` with the class-like declarations found in the project's PHP files. It reports classes that Composer cannot autoload because of PSR-4 path or case mismatches, duplicate declarations, multiple class-like declarations in a PSR-4 file, declarations outside every autoload rule, missing PSR-4 directories and PSR-4 prefixes without a trailing backslash.

Scope:

- read `composer.json` and normalize `autoload.psr-4`, `autoload.classmap`, `autoload.files` and `autoload.exclude-from-classmap`;
- recursively scan PHP files under the project root, excluding directories named `vendor` and `.git`;
- parse class, interface, trait and enum declarations with `nikic/php-parser`;
- validate PSR-4 prefixes and directories and compare each declared FQCN against the longest matching PSR-4 prefix;
- respect classmap, files and exclude-from-classmap entries when deciding whether a declaration is an orphan;
- return a deterministic `Report` and JSON serialization.

Out of scope:

- moving or renaming files, or editing `composer.json`;
- analyzing packages under `vendor`;
- executing PHP files or loading classes;
- resolving Composer's full runtime autoloader behavior beyond the `autoload` section described above.
