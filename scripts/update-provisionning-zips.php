<?php

/**
 * Download Spartoo provisionning XML (live) and refresh src/XML/*_xml_provisionning.zip
 *
 * Usage:
 *   php scripts/update-provisionning-zips.php
 *   php scripts/update-provisionning-zips.php fr de en
 *   php scripts/update-provisionning-zips.php --clean-only
 */

require __DIR__ . '/provisionning-config.php';

$cleanOnly = in_array('--clean-only', $argv, true);
$languages = [];

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--clean-only') {
        continue;
    }
    $languages[] = strtolower($arg);
}

if (empty($languages)) {
    $languages = array_keys(SPARTOO_PROVISIONNING_URLS);
}

$xmlDir = spartoo_xml_directory();
if (!is_dir($xmlDir)) {
    fwrite(STDERR, "Directory not found: $xmlDir\n");
    exit(1);
}

$removed = spartoo_clean_loose_xml_files();
if ($removed > 0) {
    echo "Cleaned $removed loose XML file(s) from src/XML/\n";
}

if ($cleanOnly) {
    echo "Done (clean only).\n";
    exit(0);
}

$ok = 0;
$failed = 0;

foreach ($languages as $lang) {
    if (!isset(SPARTOO_PROVISIONNING_URLS[$lang])) {
        echo "SKIP $lang (unknown language code)\n";
        $failed++;
        continue;
    }

    $url = SPARTOO_PROVISIONNING_URLS[$lang];
    $content = spartoo_download_provisionning($url);
    if ($content === false) {
        echo "FAIL $lang download ($url)\n";
        $failed++;
        continue;
    }

    $result = spartoo_write_provisionning_zip($lang, $content);
    if (!$result['ok']) {
        echo "FAIL $lang {$result['message']}\n";
        $failed++;
        continue;
    }

    $c = $result['counts'];
    echo sprintf(
        "OK %-2s colors=%d sizes=%d compositions=%d categories=%d zip=%s bytes\n",
        $lang,
        $c['colors'],
        $c['sizes'],
        $c['compositions'],
        $c['categories'],
        filesize(spartoo_zip_path($lang))
    );
    $ok++;
}

echo "\nSummary: $ok updated, $failed failed\n";

if ($failed > 0) {
    exit(1);
}

echo "Done.\n";
