<?php

/**
 * Compares `mago analyze` with PHPStan on one codebase, from the JSON reports bench/run.sh saves.
 *
 *     php bench/analyzer-parity.php <mago.json> <phpstan.json>
 *
 * Prints the totals, how many PHPStan lines (file:line) mago also flags, the top codes of each, and the
 * top codes on the lines only one of them flags.
 * Exits 1 if either report doesn't parse or PHPStan had internal errors.
 */

declare(strict_types=1);

[, $magoFile, $phpstanFile] = $argv + [null, null, null];
if ($magoFile === null || $phpstanFile === null) {
    fwrite(STDERR, "usage: php bench/analyzer-parity.php <mago.json> <phpstan.json>\n");
    exit(1);
}

$read = static function (string $file): array {
    $data = json_decode((string) file_get_contents($file), true);
    if (!is_array($data)) {
        fwrite(STDERR, "error: $file is not JSON\n");
        exit(1);
    }

    return $data;
};

$mago = [];
foreach ($read($magoFile)['issues'] ?? [] as $issue) {
    $span = $issue['annotations'][0]['span'] ?? [];
    $mago[] = [($span['file_id']['path'] ?? '?') . ':' . ($span['start']['line'] ?? 0), $issue['code']];
}

$report = $read($phpstanFile);
$phpstan = [];
foreach ($report['files'] ?? [] as $file => $result) {
    // A trait's issues come keyed `<path> (in context of class X)`, once per using class.
    $file = preg_replace('/ \(in context of .*\)$/', '', (string) $file);
    foreach ($result['messages'] as $message) {
        $phpstan[] = [$file . ':' . ($message['line'] ?? 0), $message['identifier'] ?? 'unidentified'];
    }
}
if (($report['errors'] ?? []) !== []) {
    fwrite(STDERR, "error: PHPStan internal errors:\n" . implode("\n", $report['errors']) . "\n");
    exit(1);
}

$lines = static fn (array $found): array => array_fill_keys(array_column($found, 0), true);
$top = static function (array $found): string {
    $counts = array_count_values(array_column($found, 1));
    arsort($counts);
    $out = '';
    foreach (array_slice($counts, 0, 15, true) as $code => $count) {
        $out .= "    $code: $count\n";
    }

    return $out;
};

$magoLines = $lines($mago);
$phpstanLines = $lines($phpstan);
$shared = count(array_intersect_key($phpstanLines, $magoLines));

echo "mago analyze vs PHPStan:\n";
printf("phpstan-issues: %d on %d lines\n", count($phpstan), count($phpstanLines));
printf("mago-issues: %d on %d lines\n", count($mago), count($magoLines));
printf("phpstan-lines-mago-flags: %d / %d\n", $shared, count($phpstanLines));
echo "  top PHPStan identifiers:\n", $top($phpstan), "  top mago analyze codes:\n", $top($mago);
echo "  PHPStan identifiers on lines mago doesn't flag:\n", $top(array_filter($phpstan, static fn (array $f): bool => !isset($magoLines[$f[0]])));
echo "  mago codes on lines PHPStan doesn't flag:\n", $top(array_filter($mago, static fn (array $f): bool => !isset($phpstanLines[$f[0]])));
