<?php

/**
 * Shared Spartoo provisionning URLs and helpers (PHP 7.2+).
 * Used by scripts/update-provisionning-zips.php and scripts/verify-provisionning-zips.php
 */

if (!defined('SPARTOO_PROVISIONNING_URLS')) {
    define('SPARTOO_PROVISIONNING_URLS', [
        'fr' => 'https://www.spartoo.com/mp/xml_provisionning.php',
        'en' => 'https://www.spartoo.co.uk/mp/xml_provisionning.php',
        'de' => 'https://www.spartoo.de/mp/xml_provisionning.php',
        'es' => 'https://www.spartoo.es/mp/xml_provisionning.php',
        'it' => 'https://www.spartoo.it/mp/xml_provisionning.php',
        'nl' => 'https://www.spartoo.nl/mp/xml_provisionning.php',
        'pl' => 'https://www.spartoo.pl/mp/xml_provisionning.php',
        'pt' => 'https://www.spartoo.pt/mp/xml_provisionning.php',
        'be' => 'https://www.spartoo.be/mp/xml_provisionning.php',
        'at' => 'https://www.spartoo.com/mp/xml_provisionning.php',
        'cz' => 'https://www.spartoo.cz/mp/xml_provisionning.php',
        'dk' => 'https://www.spartoo.dk/mp/xml_provisionning.php',
        'fi' => 'https://www.spartoo.fi/mp/xml_provisionning.php',
        'gr' => 'https://www.spartoo.gr/mp/xml_provisionning.php',
        'se' => 'https://www.spartoo.se/mp/xml_provisionning.php',
    ]);
}

function spartoo_repo_root()
{
    return dirname(__DIR__);
}

function spartoo_xml_directory()
{
    return spartoo_repo_root() . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'XML';
}

function spartoo_zip_path($lang)
{
    return spartoo_xml_directory() . DIRECTORY_SEPARATOR . strtolower($lang) . '_xml_provisionning.zip';
}

function spartoo_zip_entry_name($lang)
{
    return strtolower($lang) . '_xml_provisionning.xml';
}

/**
 * XML sections required by Spartoo\Provisionning (must exist in live feed).
 */
function spartoo_provisionning_required_sections()
{
    return [
        'products_sex',
        'colors',
        'compositions',
        'categories',
        'extra_info',
        'orders_status',
        'returns_status',
        'sizes',
        'languages',
        'currencies',
        'invoice_types',
    ];
}

/**
 * Validate raw XML matches the bundled zip format expected by Provisionning.php.
 *
 * @return array{ok: bool, message: string, warnings: string[]}
 */
function spartoo_validate_provisionning_content($content, SimpleXMLElement $xml = null)
{
    $warnings = [];

    if (strpos(ltrim($content), '<?xml version="1.0" encoding="UTF-8"?>') !== 0) {
        return ['ok' => false, 'message' => 'XML must start with <?xml version="1.0" encoding="UTF-8"?>.', 'warnings' => []];
    }

    if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
        return ['ok' => false, 'message' => 'UTF-8 BOM is not allowed.', 'warnings' => []];
    }

    if (strpos($content, "\r") !== false) {
        return ['ok' => false, 'message' => 'Line endings must be LF (Unix), not CRLF.', 'warnings' => []];
    }

    if ($xml === null) {
        $xml = spartoo_parse_provisionning_xml($content);
    }

    if (!$xml instanceof SimpleXMLElement) {
        return ['ok' => false, 'message' => 'Invalid or unreadable provisionning XML.', 'warnings' => []];
    }

    if ($xml->getName() !== 'attributs') {
        return ['ok' => false, 'message' => 'Root element must be <attributs>.', 'warnings' => []];
    }

    foreach (spartoo_provisionning_required_sections() as $section) {
        if (!isset($xml->{$section})) {
            return ['ok' => false, 'message' => "Missing required section <$section>.", 'warnings' => []];
        }
    }

    if (!isset($xml->selections)) {
        $warnings[] = 'Section <selections> is absent (removed from Spartoo live feed; getSelections() will return []).';
    }

    $firstColor = $xml->colors->color[0] ?? null;
    if ($firstColor === null || !isset($firstColor->code) || !isset($firstColor->name)) {
        return ['ok' => false, 'message' => 'Invalid <colors><color> structure (expected <code> and <name>).', 'warnings' => []];
    }

    $firstSize = $xml->sizes->size[0] ?? null;
    if ($firstSize === null || !isset($firstSize->size_name)) {
        return ['ok' => false, 'message' => 'Invalid <sizes><size> structure (expected <size_name>).', 'warnings' => []];
    }

    $firstSex = $xml->products_sex->product_sex[0] ?? null;
    if ($firstSex === null || !isset($firstSex->code) || !isset($firstSex->name)) {
        return ['ok' => false, 'message' => 'Invalid <products_sex><product_sex> structure (expected <code> and <name>).', 'warnings' => []];
    }

    $message = 'OK';
    if (!empty($warnings)) {
        $message .= ' (' . implode(' ', $warnings) . ')';
    }

    return ['ok' => true, 'message' => $message, 'warnings' => $warnings];
}

/**
 * Validate zip layout matches src/XML/{lang}_xml_provisionning.zip convention.
 *
 * @return array{ok: bool, message: string, warnings: string[]}
 */
function spartoo_validate_zip_layout($zipPath, $lang)
{
    $warnings = [];
    $entryName = spartoo_zip_entry_name($lang);

    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'message' => 'ZipArchive extension is required (ext-zip).', 'warnings' => []];
    }

    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        return ['ok' => false, 'message' => 'Unable to open zip.', 'warnings' => []];
    }

    if ($zip->locateName($entryName) === false) {
        $zip->close();
        return ['ok' => false, 'message' => "Zip must contain entry $entryName.", 'warnings' => []];
    }

    $entries = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entries[] = $zip->getNameIndex($i);
    }
    $zip->close();

    $extra = array_diff($entries, [$entryName]);
    if (!empty($extra)) {
        $warnings[] = 'Zip contains extra entries: ' . implode(', ', $extra) . ' (new zips should only contain the XML entry).';
    }

    $message = empty($warnings) ? 'OK' : implode(' ', $warnings);

    return ['ok' => true, 'message' => $message, 'warnings' => $warnings];
}

/**
 * @return string|false
 */
function spartoo_download_provisionning($url, $timeoutSeconds = 120)
{
    $context = stream_context_create([
        'http' => [
            'timeout' => $timeoutSeconds,
            'user_agent' => 'nhupham-commonservices/spartoo-provisionning-updater',
        ],
    ]);

    $content = @file_get_contents($url, false, $context);
    if ($content === false) {
        return false;
    }

    return spartoo_normalize_provisionning_xml($content);
}

function spartoo_normalize_provisionning_xml($content)
{
    if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
        $content = substr($content, 3);
    }

    $content = str_replace("\r\n", "\n", $content);
    $content = str_replace("\r", "\n", $content);

    return trim($content) . "\n";
}

/**
 * @return SimpleXMLElement|false
 */
function spartoo_parse_provisionning_xml($content)
{
    $previous = libxml_use_internal_errors(true);
    $xml = simplexml_load_string($content);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    if (!$xml instanceof SimpleXMLElement) {
        return false;
    }

    if (!isset($xml->colors) || !isset($xml->sizes)) {
        return false;
    }

    return $xml;
}

/**
 * @param SimpleXMLElement $xml
 * @return array<string, int>
 */
function spartoo_count_provisionning_sections($xml)
{
    return [
        'colors' => count($xml->colors->color ?? []),
        'sizes' => count($xml->sizes->size ?? []),
        'compositions' => count($xml->compositions->composition ?? []),
        'categories' => count($xml->categories->categorie ?? []),
        'selections' => count($xml->selections->selection ?? []),
        'extra_infos' => count($xml->extra_info->info ?? []),
        'products_sex' => count($xml->products_sex->product_sex ?? []),
        'languages' => count($xml->languages->language ?? []),
        'currencies' => count($xml->currencies->currency ?? []),
    ];
}

/**
 * @return array{ok: bool, message: string, counts: array<string, int>}
 */
function spartoo_write_provisionning_zip($lang, $xmlContent)
{
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'message' => 'ZipArchive extension is required (ext-zip).', 'counts' => []];
    }

    $xml = spartoo_parse_provisionning_xml($xmlContent);
    if ($xml === false) {
        return ['ok' => false, 'message' => 'Invalid provisionning XML.', 'counts' => []];
    }

    $structure = spartoo_validate_provisionning_content($xmlContent, $xml);
    if (!$structure['ok']) {
        return ['ok' => false, 'message' => $structure['message'], 'counts' => []];
    }

    $counts = spartoo_count_provisionning_sections($xml);
    if ($counts['colors'] < 1 || $counts['sizes'] < 1) {
        return ['ok' => false, 'message' => 'XML missing colors or sizes.', 'counts' => $counts];
    }

    $zipPath = spartoo_zip_path($lang);
    $entryName = spartoo_zip_entry_name($lang);
    $tmpXml = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $entryName . '.' . getmypid();

    if (file_put_contents($tmpXml, $xmlContent) === false) {
        return ['ok' => false, 'message' => 'Unable to write temporary XML.', 'counts' => $counts];
    }

    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        @unlink($tmpXml);
        return ['ok' => false, 'message' => 'Unable to open zip for writing.', 'counts' => $counts];
    }

    $zip->addFile($tmpXml, $entryName);
    $zip->close();
    @unlink($tmpXml);

    $layout = spartoo_validate_zip_layout($zipPath, $lang);
    if (!$layout['ok']) {
        return ['ok' => false, 'message' => $layout['message'], 'counts' => $counts];
    }

    $message = $structure['message'];
    if (!empty($layout['warnings'])) {
        $message .= ' ' . implode(' ', $layout['warnings']);
    }

    return ['ok' => true, 'message' => $message, 'counts' => $counts];
}

/**
 * Remove stray *.xml files from src/XML (only zips belong in the repo).
 *
 * @return int number of files removed
 */
function spartoo_clean_loose_xml_files()
{
    $xmlDir = spartoo_xml_directory();
    $removed = 0;

    foreach (glob($xmlDir . DIRECTORY_SEPARATOR . '*.xml') as $file) {
        if (@unlink($file)) {
            $removed++;
        }
    }

    return $removed;
}

/**
 * Read provisionning XML from a zip (ZipArchive avoids zip:// issues with spaces in paths).
 *
 * @return SimpleXMLElement|false
 */
function spartoo_load_xml_from_zip($zipPath, $entryName)
{
    if (!class_exists('ZipArchive') || !is_readable($zipPath)) {
        return false;
    }

    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        return false;
    }

    $content = $zip->getFromName($entryName);
    $zip->close();

    if ($content === false) {
        return false;
    }

    return spartoo_parse_provisionning_xml(spartoo_normalize_provisionning_xml($content));
}

/**
 * Load XML from a zip and validate provisionning sections.
 *
 * @return array{ok: bool, message: string, counts: array<string, int>}
 */
function spartoo_verify_zip($lang)
{
    $lang = strtolower($lang);
    $zipPath = spartoo_zip_path($lang);
    $entryName = spartoo_zip_entry_name($lang);

    if (!is_readable($zipPath)) {
        return ['ok' => false, 'message' => 'Zip file not found.', 'counts' => []];
    }

    $layout = spartoo_validate_zip_layout($zipPath, $lang);
    if (!$layout['ok']) {
        return ['ok' => false, 'message' => $layout['message'], 'counts' => []];
    }

    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'message' => 'ZipArchive extension is required (ext-zip).', 'counts' => []];
    }

    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        return ['ok' => false, 'message' => 'Unable to open zip.', 'counts' => []];
    }

    $rawContent = $zip->getFromName($entryName);
    $zip->close();

    if ($rawContent === false) {
        return ['ok' => false, 'message' => 'Unable to read XML inside zip.', 'counts' => []];
    }

    $content = spartoo_normalize_provisionning_xml($rawContent);
    $xml = spartoo_parse_provisionning_xml($content);
    if (!$xml instanceof SimpleXMLElement) {
        return ['ok' => false, 'message' => 'Unable to parse XML inside zip.', 'counts' => []];
    }

    $structure = spartoo_validate_provisionning_content($content, $xml);
    if (!$structure['ok']) {
        return ['ok' => false, 'message' => $structure['message'], 'counts' => []];
    }

    $counts = spartoo_count_provisionning_sections($xml);
    if ($counts['colors'] < 1 || $counts['sizes'] < 1) {
        return ['ok' => false, 'message' => 'Missing colors or sizes.', 'counts' => $counts];
    }

    $message = $structure['message'];
    if (!empty($layout['warnings'])) {
        $message .= ' ' . implode(' ', $layout['warnings']);
    }

    return ['ok' => true, 'message' => $message, 'counts' => $counts];
}
