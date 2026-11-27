<?php

declare(strict_types=1);

namespace CoreBusinessApp\Core;

if (!defined('ABSPATH')) {
    exit;
}

final class Router
{
    public static function init(): void
    {
        add_action('init', [self::class, 'addRewriteRules']);
        add_action('init', [self::class, 'maybeFlushRewrites'], 20);
        add_filter('query_vars', [self::class, 'registerQueryVars']);
        add_filter('redirect_canonical', [self::class, 'preventCanonicalRedirect'], 10, 2);
        add_action('template_redirect', [self::class, 'dispatch'], 0);
    }

    public static function maybeFlushRewrites(): void
    {
        if (get_option('cba_entra_route_flushed', '') !== '1') {
            flush_rewrite_rules(false);
            update_option('cba_entra_route_flushed', '1', true);
        }
    }

    public static function addRewriteRules(): void
    {
        add_rewrite_rule('^app(?:/(.*))?/?$', 'index.php?cba_route=app&cba_subpath=$matches[1]', 'top');
        add_rewrite_rule('^entra/?$', 'index.php?cba_route=entra', 'top');
        add_rewrite_rule('^manifest\.webmanifest$', 'index.php?cba_route=manifest', 'top');
        add_rewrite_rule('^sw\.js$', 'index.php?cba_route=sw', 'top');
        add_rewrite_rule('^pwa-icon-(192|512)\.png$', 'index.php?cba_route=icon&cba_icon_size=$matches[1]', 'top');
    }

    /**
     * @param array<int, string> $vars
     * @return array<int, string>
     */
    public static function registerQueryVars(array $vars): array
    {
        $vars[] = 'cba_route';
        $vars[] = 'cba_subpath';
        $vars[] = 'cba_icon_size';
        return $vars;
    }

    public static function preventCanonicalRedirect(string|false $redirectUrl, string $requestedUrl): string|false
    {
        if (get_query_var('cba_route', '') !== '') {
            return false;
        }
        return $redirectUrl;
    }

    public static function dispatch(): void
    {
        $route = (string) get_query_var('cba_route', '');
        if ($route === '') {
            return;
        }

        switch ($route) {
            case 'manifest':
                Pwa::renderManifest();
                break;

            case 'sw':
                Pwa::renderServiceWorker();
                break;

            case 'icon':
                $size = absint(get_query_var('cba_icon_size', 192));
                Pwa::renderDynamicIcon($size);
                break;

            case 'app':
                self::renderAppShell();
                break;

            case 'entra':
                self::renderEntraHome();
                break;
        }
    }

    private static function renderEntraHome(): void
    {
        if (is_user_logged_in()) {
            wp_safe_redirect(home_url('/app'));
            exit;
        }

        status_header(200);
        nocache_headers();

        $template = locate_template(['front-page.php', 'home.php', 'index.php']);
        if (is_string($template) && $template !== '' && is_file($template)) {
            require $template;
            exit;
        }

        self::renderAppShell();
    }

    private static function renderAppShell(): void
    {
        $subpath = trim((string) get_query_var('cba_subpath', ''), '/');
        if ($subpath === 'evolutionmanager') {
            self::renderEvolutionManager();
            return;
        }

        nocache_headers();
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');

        $template = CBA_PATH . 'templates/app-shell.php';
        if (is_file($template)) {
            require $template;
            exit;
        }

        status_header(500);
        exit('App Shell template non trovato.');
    }

    private static function renderEvolutionManager(): void
    {
        if (!is_user_logged_in()) {
            wp_safe_redirect(home_url('/entra'));
            exit;
        }

        $user = wp_get_current_user();
        if (strtolower((string) $user->user_login) !== 'admin') {
            wp_safe_redirect(home_url('/app'));
            exit;
        }

        nocache_headers();
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');

        $template = CBA_PATH . 'templates/evolution-manager.php';
        if (is_file($template)) {
            require $template;
            exit;
        }

        status_header(500);
        exit('Evolution Manager template non trovato.');
    }
}
