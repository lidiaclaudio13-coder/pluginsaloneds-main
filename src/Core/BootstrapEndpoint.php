<?php

declare(strict_types=1);

namespace CoreBusinessApp\Core;

if (!defined('ABSPATH')) {
    exit;
}

final class BootstrapEndpoint extends RestController
{
    public static function init(): void
    {
        $instance = new self();
        add_action('rest_api_init', [$instance, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        register_rest_route(self::REST_NAMESPACE, '/bootstrap', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'handleBootstrap'],
            'permission_callback' => '__return_true',
        ]);
    }

    public function handleBootstrap(\WP_REST_Request $request): \WP_REST_Response
    {
        if (!is_user_logged_in()) {
            return $this->success([
                'authenticated' => false,
                'nonce'         => wp_create_nonce('wp_rest'),
                'brand'         => Pwa::getBrandConfig(),
                'user'          => null,
                'nav'           => [],
            ]);
        }

        return $this->success(self::buildSessionPayload(wp_get_current_user()));
    }

    /**
     * @return array<string, mixed>
     */
    public static function buildSessionPayload(\WP_User $user): array
    {
        $brand = Pwa::getBrandConfig();
        $role  = Roles::getPrimaryRole($user);

        $grantedCaps = [];
        foreach (array_keys(Roles::allCapabilities()) as $cap) {
            if (user_can($user, $cap)) {
                $grantedCaps[] = $cap;
            }
        }

        return [
            'authenticated' => true,
            'nonce'         => wp_create_nonce('wp_rest'),
            'brand'         => $brand,
            'user'          => [
                'id'           => $user->ID,
                'first_name'   => (string) $user->first_name,
                'last_name'    => (string) $user->last_name,
                'display_name' => (string) $user->display_name,
                'email'        => (string) $user->user_email,
                'phone'             => (string) get_user_meta($user->ID, 'cba_phone', true),
                'client_code'       => (string) get_user_meta($user->ID, 'cba_client_code', true),
                'marketing_consent' => (string) get_user_meta($user->ID, 'cba_marketing_consent', true) === '1',
                'role'              => $role,
                'capabilities' => $grantedCaps,
            ],
            'nav'           => self::buildNavigationForRole($role, $brand['domain_labels'] ?? []),
        ];
    }

    /**
     * @param array<string, string> $labels
     * @return array<int, array<string, string>>
     */
    private static function buildNavigationForRole(string $role, array $labels): array
    {
        return match ($role) {
            'administrator', Roles::ROLE_OWNER => [
                ['id' => 'home', 'path' => '/app/home', 'label' => 'Home', 'icon' => 'home'],
                ['id' => 'agenda', 'path' => '/app/agenda', 'label' => 'Agenda', 'icon' => 'calendar'],
                ['id' => 'clients', 'path' => '/app/clients', 'label' => $labels['client_plural'] ?? 'Clienti', 'icon' => 'users'],
                ['id' => 'staff', 'path' => '/app/staff', 'label' => $labels['staff_plural'] ?? 'Operatrici', 'icon' => 'badge'],
                ['id' => 'manage', 'path' => '/app/manage', 'label' => 'Gestione Negozio', 'icon' => 'store'],
                ['id' => 'profile', 'path' => '/app/profile', 'label' => 'Profilo', 'icon' => 'user'],
            ],
            Roles::ROLE_STAFF => [
                ['id' => 'agenda', 'path' => '/app/agenda', 'label' => 'Agenda', 'icon' => 'calendar'],
                ['id' => 'clients', 'path' => '/app/clients', 'label' => $labels['client_plural'] ?? 'Clienti', 'icon' => 'users'],
                ['id' => 'profile', 'path' => '/app/profile', 'label' => 'Profilo', 'icon' => 'user'],
            ],
            default => [
                ['id' => 'home', 'path' => '/app', 'label' => 'Home', 'icon' => 'home'],
                ['id' => 'book', 'path' => '/app/book', 'label' => 'Prenota', 'icon' => 'plus-circle'],
                ['id' => 'bookings', 'path' => '/app/bookings', 'label' => $labels['booking_plural'] ?? 'Appuntamenti', 'icon' => 'calendar'],
                ['id' => 'profile', 'path' => '/app/profile', 'label' => 'Profilo', 'icon' => 'user'],
            ],
        };
    }
}
