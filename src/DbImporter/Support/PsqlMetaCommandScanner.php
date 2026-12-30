<?php

declare(strict_types=1);

namespace Wnx\LaravelBackupRestore\DbImporter\Support;

use Generator;
use Wnx\LaravelBackupRestore\DbImporter\Exceptions\DumpContainsMetaCommand;

/**
 * psql reads backslash meta-commands from stdin whether or not stdin is a
 * terminal, and `\!` runs a shell command. There is no psql flag that turns
 * that off, so a dump from a disk an attacker can write to is a shell script.
 *
 * This scanner passes the dump through line by line and refuses any line psql
 * could read as a meta-command that pg_dump does not write itself.
 *
 * It does not track strings, comments or dollar-quotes. Doing that means
 * copying psql's lexer, and every place the copy disagrees with psql is a way
 * past the check. Instead, a backslash outside COPY data is refused unless the
 * whole line is a meta-command pg_dump writes. A dump with a backslash inside a
 * string literal or a function body is refused too, and has to be imported
 * with `allow_psql_meta_commands`.
 *
 * The checks work on bytes and do not assume an encoding. A dump can switch
 * psql to a client encoding like SJIS, where a byte of 0x80 or above followed
 * by a backslash is one character, and the COPY data check accounts for that.
 */
class PsqlMetaCommandScanner
{
    /**
     * The escapes COPY TO writes in text format, besides `\\`.
     */
    protected const string COPY_ESCAPES = 'Nbfnrtv';

    /**
     * The psql meta-commands that a backslash followed by one of the COPY
     * escape letters can spell, and that read arguments. psql runs text in
     * backticks inside a meta-command's arguments as a shell command.
     *
     * Commands that take no arguments (`\r`, `\flush`, `\flushrequest`) are
     * left out: psql discards anything after them without running backticks.
     * Check this list when a new psql release adds a meta-command starting
     * with b, f, n, N, r, t or v.
     *
     * @var array<int, string>
     */
    protected const array COMMANDS_WITH_ARGUMENTS = [
        'bind',
        'bind_named',
        'f',
        'restrict',
        't',
        'timing',
    ];

    /**
     * The whitespace that ends a meta-command's name in psql, which is
     * `[ \t\n\r\f\v]` in psqlscanslash.l.
     */
    protected const string PSQL_WHITESPACE = " \t\n\r\f\v";

    protected bool $inCopyData = false;

    /**
     * Yields the dump one line at a time so the whole file is never held in
     * memory.
     *
     * @param  resource  $stream
     * @return Generator<int, string>
     *
     * @throws DumpContainsMetaCommand
     */
    public function pipe($stream): Generator
    {
        $lineNumber = 0;

        try {
            while (($line = fgets($stream)) !== false) {
                $lineNumber++;

                // psql reads lines as C strings. It drops everything after a
                // NUL byte, including the newline, and appends the next line,
                // so its lines would no longer match the ones checked here.
                // PostgreSQL text cannot contain a NUL byte, so pg_dump never
                // writes one to a plain-text dump.
                if (str_contains($line, "\0")) {
                    throw DumpContainsMetaCommand::nulByte($lineNumber);
                }

                if ($this->inCopyData) {
                    $this->guardCopyDataLine($line, $lineNumber);
                } else {
                    $this->guardScriptLine($line, $lineNumber);
                }

                yield $line;
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * psql starts a meta-command at any unquoted backslash on a line, and a
     * second backslash on the same line starts another one. A line outside
     * COPY data may only contain a backslash if the whole line is one of the
     * meta-commands pg_dump writes, with no backslash or backtick in its
     * arguments.
     *
     * @throws DumpContainsMetaCommand
     */
    protected function guardScriptLine(string $line, int $lineNumber): void
    {
        $backslash = strpos($line, '\\');

        if ($backslash === false) {
            if ($this->startsCopyData($line)) {
                $this->inCopyData = true;
            }

            return;
        }

        if ($this->isMetaCommandWrittenByPgDump(rtrim($line, "\r\n"))) {
            return;
        }

        throw DumpContainsMetaCommand::found($lineNumber, $this->metaCommandAt($line, $backslash));
    }

    /**
     * `\.` ends COPY data, `\connect` comes from pg_dump --create and
     * pg_dumpall, and `\restrict` / `\unrestrict` are written by pg_dump 18
     * and later with an alphanumeric key.
     */
    protected function isMetaCommandWrittenByPgDump(string $line): bool
    {
        return $line === '\.'
            || preg_match('/^\\\\(?:c|connect)[ \t]+[^\\\\`]+$/', $line) === 1
            || preg_match('/^\\\\(?:restrict|unrestrict)[ \t]+[A-Za-z0-9]+$/', $line) === 1;
    }

    protected function startsCopyData(string $line): bool
    {
        return preg_match('/^\s*COPY\s.*\sFROM\s+stdin\s*;\s*$/i', $line) === 1;
    }

    /**
     * Without a lexer the scanner cannot tell whether a `COPY ... FROM stdin;`
     * line is a real statement or text inside a string literal. If it is
     * text, psql reads the lines that follow as script, not as data. So COPY
     * data is only let through if psql could not run anything harmful when
     * reading it as script:
     *
     * - Every backslash is one of the escapes COPY TO writes. psql reads such
     *   an escape as a meta-command whose name starts with one of those
     *   letters, and none of those commands touch the shell or the
     *   filesystem.
     * - No backtick follows one of those commands that takes arguments.
     *
     * @throws DumpContainsMetaCommand
     */
    protected function guardCopyDataLine(string $line, int $lineNumber): void
    {
        $content = rtrim($line, "\r\n");

        if ($content === '\.') {
            $this->inCopyData = false;

            return;
        }

        $length = strlen($content);
        $offset = 0;

        while (($start = strpos($content, '\\', $offset)) !== false) {
            $runLength = strspn($content, '\\', $start);
            $end = $start + $runLength;
            $next = $content[$end] ?? '';

            // In a run of an odd length the last backslash escapes the next
            // character. If the byte before the run is 0x80 or above, psql may
            // read it and the first backslash as one character in a multibyte
            // client encoding, which shifts how the rest of the run pairs up.
            $lastBackslashMayEscape = $runLength % 2 === 1
                || ($start > 0 && ord($content[$start - 1]) >= 0x80);

            if ($lastBackslashMayEscape && ($next === '' || ! str_contains(static::COPY_ESCAPES, $next))) {
                throw DumpContainsMetaCommand::found($lineNumber, $this->metaCommandAt($content, $end - 1));
            }

            // psql reads a meta-command's name up to the next whitespace or
            // backslash, and its arguments up to the end of the line. Every
            // run is checked, whether or not it pairs up, so a shift in
            // pairing cannot hide a command.
            $nameLength = strcspn($content, static::PSQL_WHITESPACE.'\\', $end);
            $name = substr($content, $end, $nameLength);
            $afterName = $end + $nameLength;

            if (in_array($name, static::COMMANDS_WITH_ARGUMENTS, true)
                && $afterName < $length
                && $content[$afterName] !== '\\'
                && str_contains(substr($content, $afterName), '`')) {
                throw DumpContainsMetaCommand::found($lineNumber, '\\'.$name);
            }

            $offset = $end;
        }
    }

    protected function metaCommandAt(string $line, int $offset): string
    {
        preg_match('/^\\\\[^\s\\\\]*/', substr($line, $offset), $matches);

        return $matches[0] ?? '\\';
    }
}
