<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
$v = '1.1.4';
$i18nUi = require APP_DIR . '/i18n_ui.php';
$uiByLang = ['id' => [], 'es' => [], 'fr' => []];
foreach ($i18nUi['strings'] as $enKey => $translations) {
    foreach (['id', 'es', 'fr'] as $langCode) {
        if (isset($translations[$langCode])) {
            $uiByLang[$langCode][$enKey] = $translations[$langCode];
        }
    }
}
$i18nPayload = [
    'languages' => $i18nUi['languages'],
    'locales' => $i18nUi['locales'],
    'templates' => $i18nUi['templates'],
    'ui' => $uiByLang,
];
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, maximum-scale=1">
    <meta name="theme-color" content="#3c2a1e">
    <meta name="description" content="AVEENO SKINCARE AI — AI Skincare Match & Routine Advisor. Personalized Aveeno product matches, daily routines and ingredient compatibility checks.">
    <title>AVEENO SKINCARE AI — AI Skincare Match &amp; Routine Advisor</title>
    <link rel="preload" href="assets/fonts/cormorant-garamond-600.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="assets/fonts/dm-sans-400.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="assets/css/styles.css?v=<?= $v ?>">
</head>
<body>
    <div class="stage" aria-hidden="true"></div>
    <main class="device" id="device">
        <div id="app" class="app" aria-live="polite">
            <div class="boot">
                <div class="boot-logo">Aveeno<span>®</span></div>
                <p>Science-Backed Care for Your Skin</p>
                <div class="boot-dots"><i></i><i></i><i></i></div>
            </div>
        </div>
        <div id="toast-root" class="toast-root" aria-live="assertive"></div>
    </main>
    <noscript>
        <div class="noscript">AVEENO SKINCARE AI needs JavaScript enabled to run the camera analysis and personalised advisor.</div>
    </noscript>
    <script>window.AVEENO_I18N = <?= json_encode($i18nPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
    <script src="assets/js/app.js?v=<?= $v ?>" defer></script>
</body>
</html>
