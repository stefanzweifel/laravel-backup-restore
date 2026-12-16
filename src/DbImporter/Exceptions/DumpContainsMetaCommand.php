<?php

declare(strict_types=1);

namespace Wnx\LaravelBackupRestore\DbImporter\Exceptions;

use RuntimeException;

class DumpContainsMetaCommand extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $lineNumber,
        public readonly string $metaCommand,
    ) {
        parent::__construct($message);
    }

    public static function found(int $lineNumber, string $metaCommand): self
    {
        return new self(
            "The dump contains `{$metaCommand}` on line {$lineNumber}, which psql may run as a meta-command. ".
            'psql runs meta-commands such as `\!` as shell commands, so a dump is refused if it has a '.
            'backslash outside COPY data that pg_dump does not write itself, even one inside a string literal. '.
            'Set `backup-restore.allow_psql_meta_commands` to true to import a dump you trust.',
            $lineNumber,
            $metaCommand,
        );
    }
}
