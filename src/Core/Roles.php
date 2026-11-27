<?php

declare(strict_types=1);

namespace CoreBusinessApp\Core;

if (!defined('ABSPATH')) {
    exit;
}

final class Roles
{
    public const ROLE_OWNER  = 'business_owner';
    public const ROLE_STAFF  = 'business_staff';
    public const ROLE_CLIENT = 'business_client';

    /**
     * @return array<string, bool>
     */
    public static function allCapabilities(): array
    {
        return [
            'cba_access_app'          => true,
            'cba_manage_business'     => true,
            'cba_manage_staff'        => true,
            'cba_manage_services'     => true,
            'cba_view_all_bookings'   => true,
            'cba_view_own_bookings'   => true,
            'cba_manage_bookings'     => true,
            'cba_manage_clients'      => true,
            'cba_manage_client_notes' => true,
            'cba_book_appointment'    => true,
        ];
    }

    public static function register(): void
    {
        remove_role(self::ROLE_OWNER);
        remove_role(self::ROLE_STAFF);
        remove_role(self::ROLE_CLIENT);

        add_role(self::ROLE_OWNER, 'Titolare Attività', ['read' => true] + self::allCapabilities());

        add_role(self::ROLE_STAFF, 'Operatore / Staff', [
            'read'                    => true,
            'cba_access_app'          => true,
            'cba_view_own_bookings'   => true,
            'cba_manage_bookings'     => true,
            'cba_manage_clients'      => true,
            'cba_manage_client_notes' => true,
            'cba_book_appointment'    => true,
        ]);

        add_role(self::ROLE_CLIENT, 'Cliente', [
            'read'                  => true,
            'cba_access_app'        => true,
            'cba_view_own_bookings' => true,
            'cba_book_appointment'  => true,
        ]);

        $admin = get_role('administrator');
        if ($admin instanceof \WP_Role) {
            foreach (array_keys(self::allCapabilities()) as $cap) {
                $admin->add_cap($cap, true);
            }
        }
    }

    public static function init(): void
    {
        add_action('admin_init', [self::class, 'blockWpAdminForAppRoles']);
        add_action('after_setup_theme', [self::class, 'hideAdminBarForAppRoles']);
        add_filter('login_redirect', [self::class, 'redirectAppRolesAfterLogin'], 10, 3);
    }

    public static function blockWpAdminForAppRoles(): void
    {
        if (wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)) {
            return;
        }

        if (is_user_logged_in() && !current_user_can('manage_options')) {
            wp_safe_redirect(home_url('/app'));
            exit;
        }
    }

    public static function hideAdminBarForAppRoles(): void
    {
        if (!is_user_logged_in()) {
            return;
        }

        $user = wp_get_current_user();
        if ($user->user_login !== 'admin') {
            show_admin_bar(false);
            add_filter('show_admin_bar', '__return_false', 99);
        }
    }

    public static function redirectAppRolesAfterLogin(string $redirectTo, string $requestedRedirectTo, \WP_User|\WP_Error $user): string
    {
        if ($user instanceof \WP_User && !user_can($user, 'manage_options')) {
            return home_url('/app');
        }
        return $redirectTo;
    }

    public static function getPrimaryRole(\WP_User $user): string
    {
        $priority = ['administrator', self::ROLE_OWNER, self::ROLE_STAFF, self::ROLE_CLIENT];
        foreach ($priority as $role) {
            if (in_array($role, $user->roles, true)) {
                return $role;
            }
        }
        return $user->roles[0] ?? 'guest';
    }

    public static function isBookable(\WP_User $user): bool
    {
        $meta = get_user_meta($user->ID, 'cba_bookable', true);
        return $meta === ''
            ? (self::getPrimaryRole($user) !== 'administrator')
            : ($meta === '1');
    }
}
