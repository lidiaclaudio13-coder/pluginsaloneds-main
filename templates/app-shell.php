<?php

declare(strict_types=1);

use CoreBusinessApp\Core\Pwa;

if (!defined('ABSPATH')) {
    exit;
}

$brand        = Pwa::getBrandConfig();
$appName      = (string) ($brand['app_name'] ?? 'AUREA');
$primaryColor = (string) ($brand['primary_color'] ?? '#C5A059');
// Allinea il vecchio oro di default al Brushed Champagne Gold
if (strtoupper($primaryColor) === '#B8860B') {
    $primaryColor = '#C5A059';
}

$bgColor      = (string) ($brand['bg_color'] ?? '#FAF7F2');
$surfaceColor = (string) ($brand['surface_color'] ?? '#FFFFFF');
$textColor    = (string) ($brand['text_color'] ?? '#231F20');
$icon192      = (string) ($brand['icon_192_url'] ?? home_url('/pwa-icon-192.png'));

$configPayload = [
    'restUrl'       => esc_url_raw(rest_url('core-app/v1/')),
    'nonce'         => wp_create_nonce('wp_rest'),
    'authenticated' => is_user_logged_in(),
    'brand'         => $brand,
];
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <meta name="theme-color" content="<?php echo esc_attr($primaryColor); ?>">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="<?php echo esc_attr($appName); ?>">
    <title><?php echo esc_html($appName); ?> — Area Riservata</title>

    <link rel="manifest" href="<?php echo esc_url(home_url('/manifest.webmanifest')); ?>">
    <link rel="apple-touch-icon" href="<?php echo esc_url($icon192); ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400..600;1,400..600&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..24,400,0..1,0" rel="stylesheet">

    <style>
        :root {
            --cba-primary: <?php echo esc_html($primaryColor); ?>;
            --cba-bg: <?php echo esc_html($bgColor); ?>;
            --cba-surface: <?php echo esc_html($surfaceColor); ?>;
            --cba-text: <?php echo esc_html($textColor); ?>;
        }
    </style>
    <link rel="stylesheet" href="<?php echo esc_url(CBA_URL . 'assets/css/app.css?ver=' . CBA_VERSION); ?>">
</head>
<body>
    <div id="cba-offline-banner" class="cba-banner cba-banner--offline" hidden>
        <span class="material-symbols-outlined" style="font-size:16px;">wifi_off</span>
        <span>Connessione assente — Modalità consultazione offline</span>
    </div>

    <header class="cba-header">
        <div class="cba-header__inner">
            <a href="<?php echo esc_url(home_url('/')); ?>" class="cba-brand" title="Torna al sito vetrina">
                <img
                    src="<?php echo esc_url(CBA_URL . 'assets/img/logo.png'); ?>"
                    alt="<?php echo esc_attr($appName); ?>"
                    style="height:26px;width:auto;max-width:155px;object-fit:contain;display:block;"
                >
            </a>

            <div class="cba-header__right">
                <span id="cba-role-badge" class="cba-role-pill">Area Riservata</span>
                <a href="<?php echo esc_url(home_url('/')); ?>" class="cba-site-link" aria-label="Vai al sito" title="Vai al sito">
                    <span class="material-symbols-outlined" style="font-size:18px;">arrow_outward</span>
                </a>
            </div>
        </div>
    </header>

    <div id="cba-ios-install-banner" class="cba-ios-banner" hidden>
        <div class="cba-ios-banner__text">
            <strong>Installa <?php echo esc_html($appName); ?> su iPhone</strong>
            <span>Tocca <strong>Condividi</strong> nella barra di Safari e scegli <strong>Aggiungi alla schermata Home</strong>.</span>
        </div>
        <button type="button" id="cba-dismiss-ios" class="cba-ios-banner__close" aria-label="Chiudi avviso">
            <span class="material-symbols-outlined" style="font-size:18px;">close</span>
        </button>
    </div>

    <main id="cba-viewport" class="cba-main" role="main">
        <section class="cba-card">
            <div class="cba-skeleton cba-skeleton--title"></div>
            <div class="cba-skeleton cba-skeleton--text"></div>
            <div class="cba-skeleton cba-skeleton--text" style="width:70%;"></div>
        </section>
    </main>

    <nav id="cba-bottom-nav" class="cba-bottom-nav" aria-label="Navigazione app" hidden></nav>

    <div id="cba-toast-container" class="cba-toast-container" aria-live="polite"></div>

    <script>
        window.CBA_CONFIG = <?php echo wp_json_encode($configPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    </script>
    <script type="module" src="<?php echo esc_url(CBA_URL . 'assets/js/app.js?ver=' . CBA_VERSION); ?>"></script>
</body>
</html>
