<?php

declare(strict_types=1);

namespace CoreBusinessApp\Modules\Marketing;

use CoreBusinessApp\Core\RestController;

if (!defined('ABSPATH')) {
    exit;
}

final class MarketingService extends RestController
{
    private const SETTINGS_OPTION = 'cba_shop_settings';
    private const GRAPH_VERSION   = 'v21.0';

    public static function init(): void
    {
        $instance = new self();
        add_action('rest_api_init', [$instance, 'registerRoutes']);
        add_action('cba_booking_created', [self::class, 'onBookingCreated'], 10, 1);
        add_action('cba_client_registered', [self::class, 'onClientRegistered'], 10, 2);
    }

    public function registerRoutes(): void
    {
        $canManage = static fn(): bool => current_user_can('cba_manage_business') || current_user_can('manage_options');

        register_rest_route(self::REST_NAMESPACE, '/shop/marketing/insights', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'getInsights'],
            'permission_callback' => $canManage,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/shop/marketing/export-csv', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'exportMetaAudienceCsv'],
            'permission_callback' => $canManage,
        ]);
    }

    /**
     * @return array{pixel_id: string, capi_token: string, test_code: string, city: string}
     */
    public static function getConfig(): array
    {
        $opts = get_option(self::SETTINGS_OPTION, []);
        if (!is_array($opts)) {
            $opts = [];
        }

        return [
            'pixel_id'   => sanitize_text_field((string) ($opts['meta_pixel_id'] ?? '')),
            'capi_token' => sanitize_text_field((string) ($opts['meta_capi_token'] ?? '')),
            'test_code'  => sanitize_text_field((string) ($opts['meta_test_event_code'] ?? '')),
            'city'       => sanitize_text_field((string) ($opts['marketing_city'] ?? 'Corato')),
        ];
    }

    public static function onBookingCreated(array $booking): void
    {
        $clientId = (int) ($booking['client_id'] ?? 0);
        if ($clientId <= 0 || !self::hasMarketingConsent($clientId)) {
            return;
        }

        $config = self::getConfig();
        if ($config['pixel_id'] === '' || $config['capi_token'] === '') {
            return;
        }

        self::sendCapiEvent($config, 'Schedule', self::buildHashedUserData($clientId, $config['city']), [
            'content_name' => (string) ($booking['service_name'] ?? 'Trattamento'),
            'content_type' => 'service',
            'currency'     => 'EUR',
            'value'        => self::getBookingPrice((int) ($booking['id'] ?? 0)),
        ], 'booking_' . (int) ($booking['id'] ?? 0));
    }

    public static function onClientRegistered(int $userId, bool $hasConsent): void
    {
        if ($userId <= 0 || !$hasConsent) {
            return;
        }

        $config = self::getConfig();
        if ($config['pixel_id'] === '' || $config['capi_token'] === '') {
            return;
        }

        self::sendCapiEvent($config, 'CompleteRegistration', self::buildHashedUserData($userId, $config['city']), [
            'status' => 'registered',
        ], 'reg_' . $userId);
    }

    public static function hasMarketingConsent(int $userId): bool
    {
        return get_user_meta($userId, 'cba_marketing_consent', true) === '1';
    }

    public function getInsights(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        try {
            global $wpdb;
            $p           = $wpdb->prefix;
            $bookingsTbl = $p . 'cba_bookings';
            $servicesTbl = $p . 'cba_services';

            $clients          = get_users(['role' => 'business_client', 'fields' => ['ID']]);
            $totalClients     = is_array($clients) ? count($clients) : 0;
            $consentedClients = 0;
            foreach ((array) $clients as $c) {
                $cid = is_object($c) ? (int) ($c->ID ?? 0) : (int) $c;
                if ($cid > 0 && self::hasMarketingConsent($cid)) {
                    $consentedClients++;
                }
            }

            $period    = sanitize_key((string) ($request->get_param('period') ?? 'all'));
            $dateWhere = '';
            if ($period === 'this_month') {
                $dateWhere = $wpdb->prepare(' AND b.booking_date BETWEEN %s AND %s', current_time('Y-m-01'), current_time('Y-m-t'));
            } elseif ($period === 'last_month') {
                $nowTs     = (int) current_time('timestamp');
                $dateWhere = $wpdb->prepare(
                    ' AND b.booking_date BETWEEN %s AND %s',
                    date('Y-m-01', strtotime('first day of last month', $nowTs)),
                    date('Y-m-t', strtotime('last day of last month', $nowTs))
                );
            }

            $summary = $wpdb->get_row(
                "SELECT COUNT(b.id) AS total_bookings, COALESCE(SUM(s.price), 0) AS total_revenue
                 FROM {$bookingsTbl} b
                 LEFT JOIN {$servicesTbl} s ON s.id = b.service_id
                 WHERE b.status IN ('confirmed', 'completed'){$dateWhere}",
                ARRAY_A
            ) ?: [];

            $totalBookings = (int) ($summary['total_bookings'] ?? 0);
            $totalRevenue  = (float) ($summary['total_revenue'] ?? 0);

            $repeatClients = (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM (
                    SELECT client_id FROM {$bookingsTbl}
                    WHERE status IN ('confirmed', 'completed')
                    GROUP BY client_id
                    HAVING COUNT(*) >= 2
                ) AS t"
            );

            $topServices = $wpdb->get_results(
                "SELECT s.id, s.name, COUNT(b.id) AS bookings_count, COALESCE(SUM(s.price), 0) AS revenue
                 FROM {$bookingsTbl} b
                 INNER JOIN {$servicesTbl} s ON s.id = b.service_id
                 WHERE b.status IN ('confirmed', 'completed'){$dateWhere}
                 GROUP BY s.id, s.name
                 ORDER BY bookings_count DESC, revenue DESC
                 LIMIT 6",
                ARRAY_A
            ) ?: [];

            $staffBreakdown = $wpdb->get_results(
                "SELECT b.staff_id, COALESCE(u.display_name, 'Non assegnata') AS staff_name,
                        COUNT(b.id) AS bookings_count, COALESCE(SUM(s.price), 0) AS revenue
                 FROM {$bookingsTbl} b
                 LEFT JOIN {$servicesTbl} s ON s.id = b.service_id
                 LEFT JOIN {$wpdb->users} u ON u.ID = b.staff_id
                 WHERE b.status IN ('confirmed', 'completed'){$dateWhere}
                 GROUP BY b.staff_id, u.display_name
                 ORDER BY revenue DESC, bookings_count DESC",
                ARRAY_A
            ) ?: [];

            return $this->success([
                'period'            => $period,
                'total_clients'     => $totalClients,
                'consented_clients' => $consentedClients,
                'repeat_clients'    => $repeatClients,
                'total_bookings'    => $totalBookings,
                'total_revenue'     => round($totalRevenue, 2),
                'avg_ticket'        => $totalBookings > 0 ? round($totalRevenue / $totalBookings, 2) : 0.0,
                'top_services'      => array_map(static fn(array $r): array => [
                    'id'             => (int) ($r['id'] ?? 0),
                    'name'           => (string) ($r['name'] ?? ''),
                    'bookings_count' => (int) ($r['bookings_count'] ?? 0),
                    'total_revenue'  => round((float) ($r['revenue'] ?? 0), 2),
                ], $topServices),
                'staff_breakdown'   => array_map(static fn(array $r): array => [
                    'staff_id'       => (int) ($r['staff_id'] ?? 0),
                    'staff_name'     => (string) ($r['staff_name'] ?: 'Non assegnata'),
                    'bookings_count' => (int) ($r['bookings_count'] ?? 0),
                    'total_revenue'  => round((float) ($r['revenue'] ?? 0), 2),
                ], $staffBreakdown),
            ]);
        } catch (\Throwable $e) {
            return $this->error(
                'cba_marketing_insights_error',
                $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')',
                500
            );
        }
    }

    public function exportMetaAudienceCsv(): \WP_REST_Response
    {
        global $wpdb;
        $p           = $wpdb->prefix;
        $bookingsTbl = $p . 'cba_bookings';
        $servicesTbl = $p . 'cba_services';
        $config      = self::getConfig();
        $city        = $config['city'] !== '' ? $config['city'] : 'Corato';

        $clients = get_users([
            'role'       => 'business_client',
            'meta_key'   => 'cba_marketing_consent',
            'meta_value' => '1',
        ]);

        $statsByClient = [];
        $rows          = $wpdb->get_results(
            "SELECT b.client_id, COUNT(b.id) AS cnt, COALESCE(SUM(s.price), 0) AS ltv
             FROM {$bookingsTbl} b
             LEFT JOIN {$servicesTbl} s ON s.id = b.service_id
             WHERE b.status IN ('confirmed', 'completed')
             GROUP BY b.client_id",
            ARRAY_A
        ) ?: [];

        foreach ($rows as $r) {
            $statsByClient[(int) $r['client_id']] = [
                'cnt' => (int) $r['cnt'],
                'ltv' => round((float) $r['ltv'], 2),
            ];
        }

        $fh = fopen('php://temp', 'r+');
        fputcsv($fh, ['phone', 'email', 'fn', 'ln', 'ct', 'country', 'value', 'bookings_count']);

        $exported = 0;
        foreach ($clients as $user) {
            if (!$user instanceof \WP_User) {
                continue;
            }
            $digits    = self::normalizeItalianDigits((string) get_user_meta($user->ID, 'cba_phone', true));
            $phoneMeta = $digits !== '' ? '+' . $digits : '';
            $email     = self::extractRealEmail($user);

            if ($phoneMeta === '' && $email === '') {
                continue;
            }

            $st = $statsByClient[$user->ID] ?? ['cnt' => 0, 'ltv' => 0.00];
            fputcsv($fh, [
                $phoneMeta,
                $email,
                trim((string) $user->first_name),
                trim((string) $user->last_name),
                $city,
                'IT',
                number_format((float) $st['ltv'], 2, '.', ''),
                (int) $st['cnt'],
            ]);
            $exported++;
        }

        rewind($fh);
        $csvContent = (string) stream_get_contents($fh);
        fclose($fh);

        return $this->success([
            'filename' => 'doublestyle-meta-lookalike-' . gmdate('Y-m-d') . '.csv',
            'count'    => $exported,
            'csv'      => $csvContent,
        ]);
    }

    private static function getBookingPrice(int $bookingId): float
    {
        if ($bookingId <= 0) {
            return 0.0;
        }
        global $wpdb;
        $p = $wpdb->prefix;
        return round((float) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT s.price FROM {$p}cba_bookings b
                 INNER JOIN {$p}cba_services s ON s.id = b.service_id
                 WHERE b.id = %d LIMIT 1",
                $bookingId
            )
        ), 2);
    }

    /**
     * @return array<string, mixed>
     */
    private static function buildHashedUserData(int $userId, string $city): array
    {
        $user     = get_userdata($userId);
        $userData = ['country' => [hash('sha256', 'it')]];

        if ($city !== '') {
            $userData['ct'] = [hash('sha256', strtolower(trim($city)))];
        }

        if ($user instanceof \WP_User) {
            if ($user->first_name !== '') {
                $userData['fn'] = [hash('sha256', strtolower(trim((string) $user->first_name)))];
            }
            if ($user->last_name !== '') {
                $userData['ln'] = [hash('sha256', strtolower(trim((string) $user->last_name)))];
            }
            if (RestController::hasRealEmail($user)) {
                $userData['em'] = [hash('sha256', strtolower(trim((string) $user->user_email)))];
            }
        }

        $digits = RestController::toWhatsAppDigits((string) get_user_meta($userId, 'cba_phone', true));
        if ($digits !== '') {
            $userData['ph'] = [hash('sha256', $digits)];
        }

        return $userData;
    }

    /**
     * @param array{pixel_id: string, capi_token: string, test_code: string, city: string} $config
     * @param array<string, mixed> $userData
     * @param array<string, mixed> $customData
     */
    private static function sendCapiEvent(array $config, string $eventName, array $userData, array $customData, string $eventId): void
    {
        $endpoint = sprintf(
            'https://graph.facebook.com/%s/%s/events?access_token=%s',
            self::GRAPH_VERSION,
            rawurlencode($config['pixel_id']),
            rawurlencode($config['capi_token'])
        );

        $payload = [
            'data' => [[
                'event_name'       => $eventName,
                'event_time'       => time(),
                'event_id'         => $eventId,
                'action_source'    => 'website',
                'event_source_url' => home_url('/app'),
                'user_data'        => $userData,
                'custom_data'      => $customData,
            ]],
        ];

        if ($config['test_code'] !== '') {
            $payload['test_event_code'] = $config['test_code'];
        }

        wp_remote_post($endpoint, [
            'timeout'  => 5,
            'blocking' => false,
            'headers'  => ['Content-Type' => 'application/json'],
            'body'     => (string) wp_json_encode($payload),
        ]);
    }
}
