<?php
/* Web app manifest built from config.php, so the installed app carries your name. */
$DJ_NAME = 'DJ Name';
$LANGUAGE = 'auto';
$DEFAULT_LANGUAGE = 'en';
if (is_file(__DIR__ . '/config.php')) {
    require __DIR__ . '/config.php';
}
require_once __DIR__ . '/i18n.php';
$basePath = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/') . '/';
$lang = set_pick_language((string) $LANGUAGE, (string) $DEFAULT_LANGUAGE, $basePath);
$T = set_texts($lang);

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-cache');
header('Vary: Accept-Language, Cookie');
echo json_encode([
    'name' => $DJ_NAME . ' Sets',
    'short_name' => $DJ_NAME,
    'description' => sprintf($T['manifest_desc'], $DJ_NAME),
    'start_url' => './',
    'scope' => './',
    'id' => './',
    'display' => 'standalone',
    'orientation' => 'portrait',
    'background_color' => '#0b0910',
    'theme_color' => '#0b0910',
    'lang' => $T['html_lang'],
    'icons' => [
        ['src' => 'icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => 'icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
        ['src' => 'icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
