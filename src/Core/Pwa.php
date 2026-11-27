<?php

declare(strict_types=1);

namespace CoreBusinessApp\Core;

if (!defined('ABSPATH')) {
    exit;
}

final class Pwa
{
    public const BRAND_OPTION = 'cba_brand_config';

    /**
     * @return array<string, mixed>
     */
    public static function getBrandConfig(): array
    {
        $defaults = [
            'app_name'        => get_bloginfo('name') ?: 'Studio App',
            'short_name'      => 'Salone',
            'monogram'        => 'DS',
            'primary_color'   => '#B8860B',
            'bg_color'        => '#FAF7F2',
            'surface_color'   => '#FFFFFF',
            'text_color'      => '#1F1D1A',
            'icon_192_url'    => CBA_URL . 'assets/img/icon-192.png',
            'icon_512_url'    => CBA_URL . 'assets/img/icon-512.png',
            'domain_labels'   => [
                'staff_singular'   => 'Operatrice',
                'staff_plural'     => 'Operatrici',
                'service_singular' => 'Trattamento',
                'service_plural'   => 'Trattamenti',
                'booking_singular' => 'Appuntamento',
                'booking_plural'   => 'Appuntamenti',
                'client_singular'  => 'Cliente',
                'client_plural'    => 'Clienti',
            ],
        ];

        $saved = get_option(self::BRAND_OPTION, []);
        if (!is_array($saved)) {
            return $defaults;
        }

        $merged = array_merge($defaults, $saved);
        if (isset($saved['domain_labels']) && is_array($saved['domain_labels'])) {
            $merged['domain_labels'] = array_merge($defaults['domain_labels'], $saved['domain_labels']);
        }

        return $merged;
    }

    public static function seedDefaultBrandConfig(): void
    {
        if (get_option(self::BRAND_OPTION, null) === null) {
            update_option(self::BRAND_OPTION, self::getBrandConfig(), true);
        }
    }

    public static function renderManifest(): void
    {
        $brand = self::getBrandConfig();

        $manifest = [
            'id'               => '/app',
            'name'             => (string) $brand['app_name'],
            'short_name'       => (string) $brand['short_name'],
            'description'      => 'Area riservata e prenotazioni ' . (string) $brand['app_name'],
            'start_url'        => '/app',
            'scope'            => '/',
            'display'          => 'standalone',
            'orientation'      => 'portrait',
            'launch_handler'   => ['client_mode' => 'navigate-existing'],
            'capture_links'    => 'existing-client-navigate',
            'background_color' => (string) $brand['bg_color'],
            'theme_color'      => (string) $brand['primary_color'],
            'lang'             => 'it-IT',
            'icons'            => [
                [
                    'src'     => (string) $brand['icon_192_url'],
                    'sizes'   => '192x192',
                    'type'    => 'image/png',
                    'purpose' => 'any maskable',
                ],
                [
                    'src'     => (string) $brand['icon_512_url'],
                    'sizes'   => '512x512',
                    'type'    => 'image/png',
                    'purpose' => 'any maskable',
                ],
            ],
        ];

        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: no-cache, must-revalidate');
        echo wp_json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function renderServiceWorker(): void
    {
        $cacheVersion = 'cba-static-' . CBA_VERSION;
        $cssAsset     = esc_url_raw(CBA_URL . 'assets/css/app.css?ver=' . CBA_VERSION);
        $jsAsset      = esc_url_raw(CBA_URL . 'assets/js/app.js?ver=' . CBA_VERSION);
        $utilsAsset   = esc_url_raw(CBA_URL . 'assets/js/utils.js?ver=' . CBA_VERSION);

        header('Content-Type: application/javascript; charset=utf-8');
        header('Service-Worker-Allowed: /');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

        echo <<<JS
'use strict';

const CACHE_NAME = '{$cacheVersion}';
const PRECACHE_ASSETS = [
  '{$cssAsset}',
  '{$jsAsset}',
  '{$utilsAsset}'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then((cache) => cache.addAll(PRECACHE_ASSETS))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys
          .filter((key) => key.startsWith('cba-static-') && key !== CACHE_NAME)
          .map((key) => caches.delete(key))
      )
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const { request } = event;

  if (request.method !== 'GET') {
    return;
  }

  const url = new URL(request.url);

  if (url.origin !== self.location.origin) {
    return;
  }

  // Bypass cache per rotte autenticate, HTML app shell, REST API e Nonce WP
  const isDynamicOrAuth =
    url.pathname === '/app' ||
    url.pathname.startsWith('/app/') ||
    url.pathname.startsWith('/wp-json/') ||
    url.pathname.startsWith('/wp-admin/') ||
    url.pathname === '/wp-login.php' ||
    url.searchParams.has('rest_route');

  if (isDynamicOrAuth) {
    event.respondWith(
      fetch(request).catch(() => {
        if (request.mode === 'navigate') {
          return new Response(
            '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Offline</title><style>body{font-family:system-ui,sans-serif;background:#FAF7F2;color:#1F1D1A;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;text-align:center}.box{max-width:340px}button{background:#B8860B;color:#fff;border:0;padding:12px 20px;border-radius:10px;font-weight:600;margin-top:16px}</style></head><body><div class="box"><h2>Connessione assente</h2><p>Verifica la connessione dati o Wi-Fi per accedere all\\'app.</p><button onclick="location.reload()">Riprova</button></div></body></html>',
            { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
          );
        }
        return new Response(JSON.stringify({ code: 'offline', message: 'Connessione assente' }), {
          status: 503,
          headers: { 'Content-Type': 'application/json; charset=utf-8' }
        });
      })
    );
    return;
  }

  // Cache-First per asset statici versionati dell'app
  const isStaticAsset =
    url.pathname.includes('/assets/css/app.css') ||
    url.pathname.includes('/assets/js/') ||
    url.pathname.startsWith('/pwa-icon-');

    if (isStaticAsset) {
    event.respondWith(
      caches.match(request).then((cached) => {
        if (cached) {
          return cached;
        }
        return fetch(request).then((response) => {
          if (response && response.status === 200) {
            const copy = response.clone();
            caches.open(CACHE_NAME).then((cache) => cache.put(request, copy));
          }
          return response;
        });
      })
    );
  }
});

self.addEventListener('push', (event) => {
  let payload = {};
  try {
    payload = event.data ? event.data.json() : {};
  } catch (_) {
    payload = { body: event.data ? event.data.text() : '' };
  }

  const title = payload.title || 'Double Style';
  const options = {
    body: payload.body || '',
    icon: payload.icon || '/pwa-icon-192.png',
    badge: payload.icon || '/pwa-icon-192.png',
    tag: payload.tag || 'cba-notif',
    data: { url: payload.url || '/app' }
  };

  event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const targetPath = (event.notification.data && event.notification.data.url) || '/app';
  const targetUrl = new URL(targetPath, self.location.origin).href;

  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
      for (const client of clientList) {
        if (client.url.startsWith(self.location.origin) && 'focus' in client) {
          if ('navigate' in client) {
            client.navigate(targetUrl).catch(() => {});
          }
          return client.focus();
        }
      }
      if (self.clients.openWindow) {
        return self.clients.openWindow(targetUrl);
      }
      return undefined;
    })
  );
});
JS;
        exit;
    }

    public static function renderDynamicIcon(int $size): void
    {
        $size      = in_array($size, [192, 512], true) ? $size : 192;
        $localIcon = CBA_PATH . 'assets/img/icon-' . $size . '.png';
        if (is_file($localIcon)) {
            header('Content-Type: image/png');
            header('Cache-Control: public, max-age=86400');
            readfile($localIcon);
            exit;
        }

        $brand = self::getBrandConfig();
        $hex = ltrim((string) $brand['primary_color'], '#');
        if (strlen($hex) !== 6) {
            $hex = 'B8860B';
        }

        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));

        header('Content-Type: image/png');
        header('Cache-Control: public, max-age=86400');

        if (!function_exists('imagecreatetruecolor')) {
            // Fallback PNG 1x1 trasparente se GD non è disponibile
            echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
            exit;
        }

        $img = imagecreatetruecolor($size, $size);
        $bg = imagecolorallocate($img, $r, $g, $b);
        $fg = imagecolorallocate($img, 255, 255, 255);
        imagefill($img, 0, 0, $bg);

        $monogram = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string) $brand['monogram']) ?: 'AP', 0, 2));
        $font = 5;
        $charWidth = imagefontwidth($font) * strlen($monogram);
        $charHeight = imagefontheight($font);

        // Disegna su canvas piccolo e scala per testo nitido e centrato (senza font TTF esterni)
        $tmpW = max(48, $charWidth + 16);
        $tmpH = $tmpW;
        $tmp = imagecreatetruecolor($tmpW, $tmpH);
        $tmpBg = imagecolorallocate($tmp, $r, $g, $b);
        $tmpFg = imagecolorallocate($tmp, 255, 255, 255);
        imagefill($tmp, 0, 0, $tmpBg);
        imagestring(
            $tmp,
            $font,
            (int) (($tmpW - $charWidth) / 2),
            (int) (($tmpH - $charHeight) / 2),
            $monogram,
            $tmpFg
        );

        imagecopyresampled($img, $tmp, 0, 0, 0, 0, $size, $size, $tmpW, $tmpH);
        imagepng($img);
        imagedestroy($tmp);
        imagedestroy($img);
        exit;
    }
}
