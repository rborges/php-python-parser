<?php

/**
 * Compares the lexer with the tokens written by oracle_tokens.py.
 *
 * Usage: php tools/compare_tokens.php build/tokens.jsonl [differences to show]
 */

declare(strict_types=1);

use RBorges\PythonParser\Lexer;
use RBorges\PythonParser\SyntaxError;

require __DIR__ . '/../vendor/autoload.php';

/** @var list<string> $argv */
$oracle = fopen($argv[1] ?? '', 'r');
if ($oracle === false) {
    exit(1);
}
$show = (int) ($argv[2] ?? 10);

$compared = $skipped = $failed = $lines = 0;
$seconds = 0.0;
while (($json = fgets($oracle)) !== false) {
    /** @var array{path: string, valid: bool, tokens: list<list<string|int>>} $entry */
    $entry = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    if (!$entry['valid']) {
        $skipped++;
        continue;
    }

    $compared++;
    $code = (string) file_get_contents($entry['path']);
    $difference = null;
    try {
        $startedAt = hrtime(true);
        $tokens = Lexer::tokenize($code);
        $seconds += (hrtime(true) - $startedAt) / 1e9;
        $lines += substr_count($code, "\n");
        foreach ($entry['tokens'] as $index => $expected) {
            $token = $tokens[$index] ?? null;
            $actual = $token === null ? null : [$token->type->value, $token->text, $token->line, $token->column, $token->endLine, $token->endColumn];
            if ($actual !== $expected) {
                $difference = 'expected ' . json_encode($expected) . "\n    actual   " . json_encode($actual);
                break;
            }
        }
        if ($difference === null && count($tokens) !== count($entry['tokens'])) {
            $difference = 'extra tokens at the end';
        }
    } catch (SyntaxError $error) {
        $difference = 'rejected: ' . $error->getMessage();
    }

    if ($difference !== null && $failed++ < $show) {
        echo $entry['path'], "\n    ", $difference, "\n";
    }
}

printf(
    "%d files compared, %d different, %d skipped (rejected by Python); %d lines, %s lines/s\n",
    $compared,
    $failed,
    $skipped,
    $lines,
    $seconds > 0 ? number_format($lines / $seconds) : '-',
);
exit($compared === 0 || $failed > 0 ? 1 : 0);
