<?php

declare(strict_types=1);

use Wnx\LaravelBackupRestore\DbImporter\Exceptions\DumpContainsMetaCommand;
use Wnx\LaravelBackupRestore\DbImporter\Support\PsqlMetaCommandScanner;

function scan(string $dump): string
{
    $stream = fopen('php://memory', 'r+b');
    fwrite($stream, $dump);
    rewind($stream);

    return implode('', iterator_to_array((new PsqlMetaCommandScanner)->pipe($stream), false));
}

it('passes a real pg_dump through unchanged', function (string $fixture) {
    $dump = file_get_contents(lbrFixture($fixture));

    expect(scan($dump))->toBe($dump);
})->with([
    '2023-03-04-pgsql-no-compression-no-encryption.sql',
    '2023-01-28-mysql-no-compression-no-encryption.sql',
]);

it('allows the meta-commands pg_dump emits', function (string $line) {
    expect(scan($line."\n"))->toBe($line."\n");
})->with([
    '\.',
    '\connect laravel_backup_restore',
    '\connect -reuse-previous=on "dbname=\'app\'"',
    '\c laravel_backup_restore',
    '\restrict DswmQJ1bcOabBchaoNgtWZ1OBO4taGlcDTHRmUnccpDcY3Pcha4PHHiwgLxIrdg',
    '\unrestrict DswmQJ1bcOabBchaoNgtWZ1OBO4taGlcDTHRmUnccpDcY3Pcha4PHHiwgLxIrdg',
]);

it('allows Windows line endings on the meta-commands pg_dump emits', function () {
    $dump = "\\connect app\r\nSELECT 1;\r\n";

    expect(scan($dump))->toBe($dump);
});

it('refuses a meta-command that pg_dump does not emit', function (string $line, string $expected) {
    expect(fn () => scan("SET client_encoding = 'UTF8';\n".$line."\nSELECT 1;\n"))
        ->toThrow(DumpContainsMetaCommand::class, $expected);
})->with([
    ['\! touch /tmp/pwned', '\!'],
    ['   \! touch /tmp/pwned', '\!'],
    ['\!touch /tmp/pwned', '\!touch'],
    ['\i /etc/passwd', '\i'],
    ['\copy users from program \'touch /tmp/pwned\'', '\copy'],
    ['\o |touch /tmp/pwned', '\o'],
    ['\g |touch /tmp/pwned', '\g'],
]);

it('refuses a meta-command that is not at the start of a line', function (string $dump, string $expected) {
    // psql starts a meta-command at an unquoted backslash anywhere, so a
    // line-anchored check misses all of these.
    expect(fn () => scan($dump))->toThrow(DumpContainsMetaCommand::class, $expected);
})->with([
    'after a semicolon' => ["SELECT 1; \\! touch /tmp/pwned_midline\n", '\!'],
    'after a tab' => ["CREATE TABLE a(i int);\t\\!touch /tmp/pwned2\n", '\!touch'],
    'after a block comment' => ["SELECT 1 /* c */ \\! touch /tmp/pwned_block\n", '\!'],
    'mid-statement, no terminator' => ["SELECT 1\n\\! touch /tmp/pwned_continuation\n;\n", '\!'],
    'after a closed string' => ["SELECT 'x' \\! touch /tmp/pwned_after_string\n", '\!'],
]);

it('refuses a second meta-command or a backtick on a line pg_dump writes', function (string $line, string $expected) {
    // psql starts a new meta-command at every unquoted backslash on a line,
    // and runs text in backticks inside a meta-command's arguments.
    expect(fn () => scan($line."\n"))->toThrow(DumpContainsMetaCommand::class, $expected);
})->with([
    'a second command after \connect' => ['\connect postgres \! touch /tmp/pwned', '\connect'],
    'backticks in \connect' => ['\connect `touch /tmp/pwned; echo postgres`', '\connect'],
    'backticks in \restrict' => ['\restrict abc `touch /tmp/pwned`', '\restrict'],
    'a second command after \unrestrict' => ['\unrestrict abc \! touch /tmp/pwned', '\unrestrict'],
    'text after \.' => ['\. \! touch /tmp/pwned', '\.'],
]);

it('refuses a backslash outside COPY data even where psql would not run it', function (string $dump) {
    // The scanner does not track strings, comments or dollar-quotes, so it
    // cannot tell these apart from a real meta-command.
    expect(fn () => scan($dump))->toThrow(DumpContainsMetaCommand::class);
})->with([
    'inside a line comment' => ["SELECT 1; -- \\! touch /tmp/pwned_comment\n"],
    'inside a string literal' => ["SELECT '\\! touch /tmp/pwned_string';\n"],
    'inside a multi-line string' => ["INSERT INTO t VALUES ('line one\n\\! not a command\n');\n"],
    'inside a dollar-quoted body' => ["CREATE FUNCTION f() RETURNS void AS \$\$\n\\! not a command\n\$\$ LANGUAGE sql;\n"],
    'inside a block comment' => ["/* comment\n\\! not a command\n*/\n"],
]);

it('refuses the dumps that slipped past the lexer-based scanner', function (string $dump) {
    expect(fn () => scan($dump))->toThrow(DumpContainsMetaCommand::class);
})->with([
    'a keyword ending in E before a quote' => ["SELECT CASE WHEN true THEN 'x' ELSE'\\' END; \\! touch /tmp/pwned\n"],
    'standard_conforming_strings off' => ["SET standard_conforming_strings = off;\nSELECT 'a\\''; \\! touch /tmp/pwned\n"],
    'dollar signs inside an identifier' => ["SELECT 1 AS a\$\$; \\! touch /tmp/pwned\n"],
    'a quote in a quoted identifier' => ["SELECT 1 AS \"a'b\"; \\! touch /tmp/pwned\n"],
    'dashes in a quoted identifier' => ["SELECT 1 AS \"--\"; \\! touch /tmp/pwned\n"],
    'a comment opener in a quoted identifier' => ["SELECT 1 AS \"/*\"; \\! touch /tmp/pwned\n"],
]);

it('names the line the meta-command is on', function () {
    try {
        scan("SELECT 1;\nSELECT 2;\n\\! touch /tmp/pwned\n");
    } catch (DumpContainsMetaCommand $exception) {
        expect($exception->lineNumber)->toBe(3);
        expect($exception->metaCommand)->toBe('\!');
        expect($exception->getMessage())->toContain('line 3');

        return;
    }

    $this->fail('No exception was thrown.');
});

it('passes the escapes COPY TO writes in COPY data', function () {
    $dump = implode("\n", [
        'COPY public.posts (id, body, deleted_at) FROM stdin;',
        "1\tline one\\nline two\\twith a tab\t\\N",
        "2\tC:\\\\Users\\\\app\t\\N",
        "3\t\\b\\f\\r\\v\t2026-01-01",
        "4\tMarkdown with `code`\\n\\n```php\\necho 1;\\n```\t\\N",
        "5\t\\N\tcode in `backticks` after a null",
        '\.',
        'SELECT 1;',
        '',
    ]);

    expect(scan($dump))->toBe($dump);
});

it('passes non-ASCII text next to COPY escapes', function () {
    $dump = "COPY t (a) FROM stdin;\ncafé\\nnaïve\\tdéjà vu\\\\n\n\\.\n";

    expect(scan($dump))->toBe($dump);
});

it('refuses a backslash in COPY data that COPY TO does not write', function (string $row, string $expected) {
    $dump = "COPY t (a) FROM stdin;\n{$row}\n\\.\n";

    expect(fn () => scan($dump))->toThrow(DumpContainsMetaCommand::class, $expected);
})->with([
    'a shell command' => ['\! touch /tmp/pwned', '\!'],
    'after a field' => ["1\t\\! touch /tmp/pwned", '\!'],
    'after an escaped backslash' => ['a\\\\\\! touch /tmp/pwned', '\!'],
    'a lookalike terminator' => ['\.not the terminator', '\.not'],
    'a trailing backslash' => ['abc\\', '\\'],
]);

it('refuses COPY data that runs backticks when psql reads it as script', function (string $row, string $expected) {
    // Without a lexer the COPY line may be text inside a string literal, and
    // then psql reads the rows that follow as script. `\t` and friends are
    // COPY escapes and psql meta-commands, and psql runs backticks in their
    // arguments.
    $dump = "SELECT '\nCOPY t (a) FROM stdin;\n';\n{$row}\n\\.\n";

    expect(fn () => scan($dump))->toThrow(DumpContainsMetaCommand::class, $expected);
})->with([
    '\t' => ['\t `touch /tmp/pwned`', '\t'],
    '\f' => ['\f `touch /tmp/pwned`', '\f'],
    '\timing' => ['\timing `touch /tmp/pwned`', '\timing'],
    '\bind' => ['\bind `touch /tmp/pwned`', '\bind'],
    '\bind_named' => ['\bind_named s `touch /tmp/pwned`', '\bind_named'],
    'after a field' => ["1\t\\t on `touch /tmp/pwned`", '\t'],
    'after an escaped backslash' => ['a\\\\\\t `touch /tmp/pwned`', '\t'],
    '\restrict' => ['\restrict `touch /tmp/pwned`', '\restrict'],
]);

it('refuses COPY data where any whitespace psql accepts separates a command from backticks', function (string $command, string $separator) {
    $dump = "SELECT '\nCOPY t (a) FROM stdin;\n';\n{$command}{$separator}`touch /tmp/pwned`\n\\.\n";

    expect(fn () => scan($dump))->toThrow(DumpContainsMetaCommand::class, $command);
})->with([
    '\t', '\f', '\bind', '\bind_named', '\timing', '\restrict',
])->with([
    'space' => [' '],
    'tab' => ["\t"],
    'carriage return' => ["\r"],
    'carriage return and space' => ["\r "],
    'form feed' => ["\f"],
    'vertical tab' => ["\v"],
]);

it('refuses a NUL byte', function (string $dump, int $lineNumber) {
    // psql drops the rest of a line after a NUL byte, including the newline,
    // and appends the next line to what is left.
    try {
        scan($dump);
    } catch (DumpContainsMetaCommand $exception) {
        expect($exception->lineNumber)->toBe($lineNumber);
        expect($exception->getMessage())->toContain('NUL byte');

        return;
    }

    $this->fail('No exception was thrown.');
})->with([
    'in \connect arguments' => ["\\connect app\0\n`touch /tmp/pwned`\n", 1],
    'in COPY data' => ["SELECT '\nCOPY t (a) FROM stdin;\n';\n\\t\0\n `touch /tmp/pwned`\n\\.\n", 4],
    'on a line without a backslash' => ["SELECT 1;\0\n", 1],
]);

it('passes carriage returns in COPY data that no backtick follows', function () {
    $dump = "COPY t (a) FROM stdin;\nfoo\\t\rbar\n\\.\n";

    expect(scan($dump))->toBe($dump);
});

it('refuses a backslash run that a multibyte client encoding would pair differently', function () {
    // After `SET client_encoding = 'SJIS'` psql reads 0x81 and the following
    // backslash as one character, so `\\!` becomes the meta-command `\!`.
    $dump = "COPY t (a) FROM stdin;\n\x81\\\\! touch /tmp/pwned\n\\.\n";

    expect(fn () => scan($dump))->toThrow(DumpContainsMetaCommand::class, '\!');
});

it('refuses a meta-command that follows COPY data', function () {
    $dump = "COPY public.users (id) FROM stdin;\n1\n\\.\n\\! touch /tmp/pwned\n";

    expect(fn () => scan($dump))->toThrow(DumpContainsMetaCommand::class);
});

it('still refuses a meta-command after a string literal closes', function () {
    $dump = "INSERT INTO t VALUES ('a''b');\n\\! touch /tmp/pwned\n";

    expect(fn () => scan($dump))->toThrow(DumpContainsMetaCommand::class);
});
