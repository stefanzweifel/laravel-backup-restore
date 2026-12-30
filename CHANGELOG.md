# Changelog

All notable changes to `laravel-backup-restore` will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/en/1.0.0/)
and this project adheres to [Semantic Versioning](http://semver.org/spec/v2.0.0.html).

## [Unreleased](https://github.com/stefanzweifel/laravel-backup-restore/compare/v2.1.2...HEAD)

## [v2.1.2](https://github.com/stefanzweifel/laravel-backup-restore/compare/v2.1.1...v2.1.2) - 2026-12-30

### Security

- Fix three bypasses of the psql meta-command check that let a crafted PostgreSQL dump run shell commands during a restore, even with `allow_psql_meta_commands` set to `false` ([GHSA-vgv3-j5fv-ghvq](https://github.com/stefanzweifel/laravel-backup-restore/security/advisories/GHSA-vgv3-j5fv-ghvq))

Plain-text PostgreSQL dumps that contain a NUL byte are now refused. `pg_dump` doesn't write NUL bytes to plain-text dumps, so regular backups are not affected.

## [v2.1.1](https://github.com/stefanzweifel/laravel-backup-restore/compare/v2.1.0...v2.1.1) - 2026-12-16

### Security

- Fix a bypass of the psql meta-command check that let a crafted PostgreSQL dump run shell commands during a restore, even with `allow_psql_meta_commands` set to `false` ([GHSA-7x3j-cp2v-qfch](https://github.com/stefanzweifel/laravel-backup-restore/security/advisories/GHSA-7x3j-cp2v-qfch))

The check tracked SQL strings, comments and dollar-quoted bodies with its own parser. Wherever that parser read a dump differently from psql, a `\!` command slipped through. The check now looks at each line on its own and no longer parses SQL.

**This changes which dumps are accepted.** Outside COPY data, a plain-text PostgreSQL dump is refused if it contains a backslash anywhere other than the meta-commands pg_dump writes itself (`\connect`, `\restrict`, `\unrestrict` and `\.`). This includes backslashes inside string literals, function bodies and comments. If a dump you trust is refused, set `backup-restore.allow_psql_meta_commands` to `true` to import it. Custom-format dumps are restored with `pg_restore` and are not affected.

### Changes

- Remove ext-zip platform requirement override for PHP 8.6 ([#136](https://github.com/stefanzweifel/laravel-backup-restore/pull/136))
- Bump ikalnytskyi/action-setup-postgres from 8 to 9 ([#135](https://github.com/stefanzweifel/laravel-backup-restore/pull/135))

## [v2.1.0](https://github.com/stefanzweifel/laravel-backup-restore/compare/v2.0.0...v2.1.0) - 2026-10-24

### Added

- Add Support for PHP 8.6 ([#133](https://github.com/stefanzweifel/laravel-backup-restore/pull/133))

## [v2.0.0](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.9.7...v2.0.0) - 2026-10-16

v2 no longer imports dumps through a shell. Before, the package built the import as a command string and ran it through `/bin/sh -c`. It now passes an argument array straight to the database client, so a value in your connection config or a dump's file name can no longer be read as shell syntax. This closes a set of command-injection risks.

Check [UPGRADING.md](https://github.com/stefanzweifel/laravel-backup-restore/blob/main/UPGRADING.md) for details.

### Added

- Add support for Signal Handling ([#132](https://github.com/stefanzweifel/laravel-backup-restore/pull/132))
- Improve Cross Platform Support ([#126](https://github.com/stefanzweifel/laravel-backup-restore/pull/126))
- Add SECURITY.md ([#124](https://github.com/stefanzweifel/laravel-backup-restore/pull/124))

### Changed

- Refactor core to import database dumps without a shell ([#127](https://github.com/stefanzweifel/laravel-backup-restore/pull/127))
- Read SQLite dumps in chunks instead of into memory ([#131](https://github.com/stefanzweifel/laravel-backup-restore/pull/131))
- Increase PHPStan levels from 5 to 9 ([#130](https://github.com/stefanzweifel/laravel-backup-restore/pull/130))
- Check for the database client before downloading the backup ([#128](https://github.com/stefanzweifel/laravel-backup-restore/pull/128))
- Add a pre-flight check before reseting a database, improve Exceptions by adding a hint ([#125](https://github.com/stefanzweifel/laravel-backup-restore/pull/125))

## [v1.9.7](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.9.6...v1.9.7) - 2026-09-21

### Fixed

- Shell escape db connection parameters ([#123](https://github.com/stefanzweifel/laravel-backup-restore/pull/123))

### Security

- Shell escape db connection parameters ([#123](https://github.com/stefanzweifel/laravel-backup-restore/pull/123))

## [v1.9.6](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.9.5...v1.9.6) - 2026-08-20

### Changed

- Delete compressed backup before importing the database dump to free-up storage ([#122](https://github.com/stefanzweifel/laravel-backup-restore/pull/122))

## [v1.9.5](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.9.4...v1.9.5) - 2026-06-04

### Changed

- Use --backup connection ealier ([#118](https://github.com/stefanzweifel/laravel-backup-restore/pull/118))

## [v1.9.4](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.9.3...v1.9.4) - 2026-06-02

### Fixed

- Enhance dump file path validation and add related tests ([#116](https://github.com/stefanzweifel/laravel-backup-restore/pull/116), fixes GHSA-w9mx-xmg4-gc4r)

## [v1.9.3](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.9.2...v1.9.3) - 2026-05-04

### Fixed

- Fix grammar in ImportFailed exception message ([#115](https://github.com/stefanzweifel/laravel-backup-restore/pull/115))

## [v1.9.2](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.9.1...v1.9.2) - 2026-02-27

### Changed

- Add Support for Laravel 13 ([#112](https://github.com/stefanzweifel/laravel-backup-restore/pull/112))

## [v1.9.1](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.9.0...v1.9.1) - 2026-02-25

### Changed

- Add Support for laravel-backup v10 ([#111](https://github.com/stefanzweifel/laravel-backup-restore/pull/111))

## [v1.9.0](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.8.0...v1.9.0) - 2025-12-26

### Added

- Add Support for PostgreSQL Binary Dumps ([#107](https://github.com/stefanzweifel/laravel-backup-restore/pull/107))

## [v1.8.0](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.7.0...v1.8.0) - 2025-11-30

### Added

- Add Support for PHP 8.5 ([#103](https://github.com/stefanzweifel/laravel-backup-restore/pull/103))
- Add a keep option to skip the cleanup. ([#105](https://github.com/stefanzweifel/laravel-backup-restore/pull/105))

### Changed

- Drop Support for PHP 8.2 and PHP 8.3 and Laravel 10 and Laravel 11 ([#106](https://github.com/stefanzweifel/laravel-backup-restore/pull/106))

## [v1.7.0](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.6.2...v1.7.0) - 2025-09-09

### Added

- Add Support to pass MySQL Options to mysql binary ([#98](https://github.com/stefanzweifel/laravel-backup-restore/pull/98))

## [v1.6.2](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.6.1...v1.6.2) - 2025-05-14

### Fixed

- Fix Tests for modern Laravel installations ([#96](https://github.com/stefanzweifel/laravel-backup-restore/pull/96))

## [v1.6.1](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.6.0...v1.6.1) - 2025-02-14

### Changed

- Add Support for Laravel 12 ([#90](https://github.com/stefanzweifel/laravel-backup-restore/pull/90))

## [v1.6.0](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.5.2...v1.6.0) - 2025-02-07

### Added

- Include zipped file size in selection choices ([#92](https://github.com/stefanzweifel/laravel-backup-restore/pull/92))

## [v1.5.2](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.5.1...v1.5.2) - 2025-01-20

### Changed

- changed postgres restore command to use a connection uri  ([#88](https://github.com/stefanzweifel/laravel-backup-restore/pull/88))

## [v1.5.1](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.5.0...v1.5.1) - 2025-01-13

### Fixed

- Add Support for laravel/prompts v0.2 and v0.3 ([#87](https://github.com/stefanzweifel/laravel-backup-restore/pull/87))

## [v1.5.0](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.4.2...v1.5.0) - 2024-11-13

### Added

- Add Support for PHP 8.4 ([#82](https://github.com/stefanzweifel/laravel-backup-restore/pull/82))

## [v1.4.2](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.4.1...v1.4.2) - 2024-10-20

### Fixed

- Use local.root value in getAbsolutePathToLocalDecompressedBackup ([#80](https://github.com/stefanzweifel/laravel-backup-restore/pull/80))

## [v1.4.1](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.4.0...v1.4.1) - 2024-08-20

### Fixed

- Remove single quotes from restore command when restoring MySQL dump ([#79](https://github.com/stefanzweifel/laravel-backup-restore/pull/79))

## [v1.4.0](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.3.2...v1.4.0) - 2024-08-07

### Changed

- Added support for spatie/laravel-backup v9 and drop support for v8 and PHP 8.1 ([#76](https://github.com/stefanzweifel/laravel-backup-restore/pull/76))

## [v1.3.2](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.3.1...v1.3.2) - 2024-06-08

### Changed

- Show list of found files in db-dumps directory when NoDatabaseDumpsFound Exception is thrown. ([#74](https://github.com/stefanzweifel/laravel-backup-restore/pull/74))

## [v1.3.1](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.3.0...v1.3.1) - 2024-03-20

### Changed

- Display file name being downloaded ([#65](https://github.com/stefanzweifel/laravel-backup-restore/pull/65))

## [v1.3.0](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.2.0...v1.3.0) - 2024-02-07

### Added

- Add Support for Laravel 11 ([#49](https://github.com/stefanzweifel/laravel-backup-restore/pull/49))

## [v1.2.0](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.1.5...v1.2.0) - 2024-01-31

### Added

- Add Support to import bz2 compressed database dumps ([#61](https://github.com/stefanzweifel/laravel-backup-restore/pull/61))

### Changed

- Better unpacked dump detection ([#62](https://github.com/stefanzweifel/laravel-backup-restore/pull/62))

## [v1.1.5](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.1.4...v1.1.5) - 2024-01-09

### Changed

- Upgrade Pest to v2 ([#50](https://github.com/stefanzweifel/laravel-backup-restore/pull/50))

### Fixed

- Disable Process Timeout when importing Database backup ([#55](https://github.com/stefanzweifel/laravel-backup-restore/pull/55))

## [v1.1.4](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.1.3...v1.1.4) - 2023-11-13

### Fixed

- Add --host Option to psql command ([#46](https://github.com/stefanzweifel/laravel-backup-restore/pull/46))

## [v1.1.3](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.1.2...v1.1.3) - 2023-11-01

### Changed

- Update MySQL Importer to use CLI Arguments instead of Credentials File ([#42](https://github.com/stefanzweifel/laravel-backup-restore/pull/42))

### Fixed

- Respect dump_binary_path setting when importing database ([#40](https://github.com/stefanzweifel/laravel-backup-restore/pull/40))

## [v1.1.2](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.1.1...v1.1.2) - 2023-10-27

### Fixed

- Use DIRECTORY_SEPARATOR to support Windows ([#38](https://github.com/stefanzweifel/laravel-backup-restore/pull/38))

## [v1.1.1](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.1.0...v1.1.1) - 2023-10-17

### Fixed

- Use Database Connection name when generating import shell command ([#34](https://github.com/stefanzweifel/laravel-backup-restore/pull/34))

## [v1.1.0](https://github.com/stefanzweifel/laravel-backup-restore/compare/v1.0.2...v1.1.0) - 2023-10-16

### Added

- Add Support for PHP 8.3 ([#31](https://github.com/stefanzweifel/laravel-backup-restore/pull/31))

### Changed

- Replace Symfony Process with Illuminate Process ([#30](https://github.com/stefanzweifel/laravel-backup-restore/pull/30))
- Update Artisan Command to use Laravel Prompts ([#19](https://github.com/stefanzweifel/laravel-backup-restore/pull/19))

### Removed

- Drop Support for Laravel 9 ([#29](https://github.com/stefanzweifel/laravel-backup-restore/pull/29))

### Fixed

- Check if CLI Dependencies are available before starting restore process ([#28](https://github.com/stefanzweifel/laravel-backup-restore/pull/28))

## v1.0.2 - 2023-08-22

### Fixed

- Use Driver Name when creating DbImporter instead of Connection Name ([#24](https://github.com/stefanzweifel/laravel-backup-restore/pull/24))

## v1.0.1 - 2023-08-12

### Changed

- Show Connection Details in Confirmation Prompt ([#20](https://github.com/stefanzweifel/laravel-backup-restore/pull/20))

## v1.0.0 - 2023-06-15

First stable release

## v0.3.1 - 2023-05-27

### Fixed

- Update version constraint of `spatie/temporary-directory` for better compatibility with other packages.

## v0.3.0 - 2023-05-20

### Added

- Add Health Checks ([#11](https://github.com/stefanzweifel/laravel-backup-restore/pull/11))

## v0.2.0 - 2023-05-10

### Added

- Add `--reset` option to wipe database before importing backup [#8](https://github.com/stefanzweifel/laravel-backup-restore/pull/8)

## v0.1.0 - 2023-03-22

### Added

- Initial Version
