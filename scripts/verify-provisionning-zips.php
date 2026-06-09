<?php

/**
 * Verify all bundled provisionning zip files in src/XML/
 *
 * Usage:
 *   php scripts/verify-provisionning-zips.php
 *   php scripts/verify-provisionning-zips.php fr en
 */

require __DIR__ . '/provisionning-config.php';

$languages = [];
foreach (array_slice($argv, 1) as $arg) {
    $languages[] = strtolower($arg);
}

if (empty($languages)) {
    $languages = array_keys(SPARTOO_PROVISIONNING_URLS);
}

printf("%-4s %-5s %-6s %-6s %-6s %-6s %s\n", 'LANG', 'OK', 'COLORS', 'SIZES', 'CAT', 'COMP', 'MESSAGE');
$failed = 0;

foreach ($languages as $lang) {
    $result = spartoo_verify_zip($lang);
    $c = $result['counts'];
    printf(
        "%-4s %-5s %-6s %-6s %-6s %-6s %s\n",
        $lang,
        $result['ok'] ? 'yes' : 'no',
        isset($c['colors']) ? (string) $c['colors'] : '-',
        isset($c['sizes']) ? (string) $c['sizes'] : '-',
        isset($c['categories']) ? (string) $c['categories'] : '-',
        isset($c['compositions']) ? (string) $c['compositions'] : '-',
        $result['message']
    );

    if (!$result['ok']) {
        $failed++;
    }
}

if ($failed > 0) {
    fwrite(STDERR, "\n$failed language(s) failed verification.\n");
    exit(1);
}

echo "\nAll provisionning zip files are valid.\n";
