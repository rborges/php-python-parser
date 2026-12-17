<?php

/**
 * Compares the parser with the trees written by oracle_expressions.py or oracle_statements.py.
 *
 * Usage: php tools/compare_trees.php expression|module build/oracle.jsonl [differences to show]
 */

declare(strict_types=1);

use RBorges\PythonParser\Internal\ExpressionParser;
use RBorges\PythonParser\NodeDumper;
use RBorges\PythonParser\Parser;
use RBorges\PythonParser\SyntaxError;
use RBorges\PythonParser\Tools\TreeComparator;

require __DIR__ . '/../vendor/autoload.php';

/** @var list<string> $argv */
$parse = match ($argv[1] ?? '') {
    'expression' => ExpressionParser::parse(...),
    'module' => Parser::parse(...),
    default => exit(1),
};
$oracle = fopen($argv[2] ?? '', 'r');
if ($oracle === false) {
    exit(1);
}
$show = (int) ($argv[3] ?? 10);

$compared = $failed = $lines = 0;
$seconds = 0.0;
$kinds = [];
while (($json = fgets($oracle)) !== false) {
    /** @var array{code: string, tree: ?array<string, mixed>} $entry */
    $entry = json_decode($json, true, 100_000, JSON_THROW_ON_ERROR);
    $compared++;
    try {
        $startedAt = hrtime(true);
        $tree = $parse($entry['code']);
        $seconds += (hrtime(true) - $startedAt) / 1e9;
        $lines += substr_count($entry['code'], "\n");
        $difference = $entry['tree'] === null
            ? 'accepted, but Python rejects it'
            : TreeComparator::difference($entry['tree'], NodeDumper::toArray($tree));
    } catch (SyntaxError $error) {
        $difference = $entry['tree'] === null ? null : 'rejected: ' . $error->getMessage();
    }
    preg_match_all('/"_type": "(\w+)"/', $json, $matches);
    $kinds += array_flip($matches[1]);

    if ($difference !== null && $failed++ < $show) {
        echo substr($entry['code'], 0, 300), '    ', $difference, "\n";
    }
}

printf(
    "%d compared, %d different; %d node types; %d lines, %s lines/s\n",
    $compared,
    $failed,
    count($kinds),
    $lines,
    $seconds > 0 ? number_format($lines / $seconds) : '-',
);
exit($compared === 0 || $failed > 0 ? 1 : 0);
