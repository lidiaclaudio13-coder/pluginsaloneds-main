<?php

declare(strict_types=1);

namespace CoreBusinessApp\Modules\Notifications;

use CoreBusinessApp\Core\RestController;

if (!defined('ABSPATH')) {
    exit;
}

final class PushController extends RestController
{
    public static function init(): void
    {
        $instance = new self();
        if (did_action('rest_api_init') > 0) {
            $instance->registerRoutes();
        } else {
            add_action('rest_api_init', [$instance, 'registerRoutes']);
        }
    }

    public function registerRoutes(): void
    {
        register_rest_route(self::REST_NAMESPACE, '/push/vapid-key', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'getVapidKey'],
            'permission_callback' => static fn(): bool => is_user_logged_in(),
        ]);

        register_rest_route(self::REST_NAMESPACE, '/push/subscribe', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'subscribe'],
            'permission_callback' => static fn(): bool => is_user_logged_in(),
        ]);

        register_rest_route(self::REST_NAMESPACE, '/push/unsubscribe', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'unsubscribe'],
            'permission_callback' => static fn(): bool => is_user_logged_in(),
        ]);

        register_rest_route(self::REST_NAMESPACE, '/push/test', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'sendTestPush'],
            'permission_callback' => static fn(): bool => is_user_logged_in(),
        ]);
    }

    public function getVapidKey(): \WP_REST_Response|\WP_Error
    {
        $publicKey = WebPushService::getPublicKey();
        if ($publicKey === '') {
            return $this->error('cba_vapid_unavailable', 'OpenSSL EC non disponibile sul server.', 500);
        }

        return $this->success([
            'public_key'         => $publicKey,
            'subscriptions_count'=> WebPushService::countUserSubscriptions(get_current_user_id()),
        ]);
    }

    public function subscribe(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $nonceCheck = $this->verifyNonce($request);
        if (is_wp_error($nonceCheck)) {
            return $nonceCheck;
        }

        $params = $request->get_json_params() ?: $request->get_params();
        $saved  = WebPushService::saveSubscription(get_current_user_id(), is_array($params) ? $params : []);

        if (!$saved) {
            return $this->error('cba_push_subscribe_failed', 'Dati sottoscrizione push non validi.', 400);
        }

        return $this->success(['subscribed' => true]);
    }

    public function unsubscribe(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $nonceCheck = $this->verifyNonce($request);
        if (is_wp_error($nonceCheck)) {
            return $nonceCheck;
        }

        $params   = $request->get_json_params() ?: $request->get_params();
        $endpoint = esc_url_raw((string) ($params['endpoint'] ?? ''));
        WebPushService::deleteSubscription(get_current_user_id(), $endpoint);

        return $this->success(['subscribed' => false]);
    }

    public function sendTestPush(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $nonceCheck = $this->verifyNonce($request);
        if (is_wp_error($nonceCheck)) {
            return $nonceCheck;
        }

        $userId = get_current_user_id();
        $sent   = WebPushService::sendToUser($userId, [
            'title' => 'Notifiche Web App attive!',
            'body'  => 'Perfetto! Riceverai qui gli aggiornamenti direttamente nella Web App.',
            'url'   => home_url('/app'),
            'tag'   => 'cba-test-push',
        ]);

        if ($sent <= 0) {
            return $this->error('cba_push_test_failed', 'Nessuna sottoscrizione push attiva o invio rifiutato dal dispositivo.', 400);
        }

        return $this->success(['sent' => $sent, 'message' => 'Notifica Push inviata!']);
    }
}
