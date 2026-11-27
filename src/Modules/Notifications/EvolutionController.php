<?php

declare(strict_types=1);

namespace CoreBusinessApp\Modules\Notifications;

use CoreBusinessApp\Core\RestController;

if (!defined('ABSPATH')) {
    exit;
}

final class EvolutionController extends RestController
{
    private const SETTINGS_OPTION = 'cba_shop_settings';

    public static function init(): void
    {
        $instance = new self();
        add_action('rest_api_init', [$instance, 'registerRoutes']);
    }

    public function registerRoutes(): void
    {
        $isAdminUser = static fn(): bool => is_user_logged_in()
            && strtolower((string) wp_get_current_user()->user_login) === 'admin';

        register_rest_route(self::REST_NAMESPACE, '/shop/whatsapp-test', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'testWhatsAppConnection'],
            'permission_callback' => static fn(): bool => current_user_can('cba_manage_business'),
        ]);

        register_rest_route(self::REST_NAMESPACE, '/shop/sync-vps-ip', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'syncVpsIp'],
            'permission_callback' => '__return_true',
        ]);

        register_rest_route(self::REST_NAMESPACE, '/shop/evolution-manager/status', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'getEvolutionManagerStatus'],
            'permission_callback' => $isAdminUser,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/shop/evolution-manager/action', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'handleEvolutionManagerAction'],
            'permission_callback' => $isAdminUser,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/shop/evolution-manager/groups', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [$this, 'getEvolutionGroups'],
            'permission_callback' => $isAdminUser,
        ]);

        register_rest_route(self::REST_NAMESPACE, '/shop/evolution-manager/team-recipient', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'saveEvolutionTeamRecipient'],
            'permission_callback' => $isAdminUser,
        ]);
    }

    public function testWhatsAppConnection(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $res = WhatsAppService::testConnection(!empty($params['send_test']));
        if (!$res['success']) {
            return $this->error('cba_whatsapp_test_failed', $res['message'], 400, $res);
        }

        return $this->success($res);
    }

    public function syncVpsIp(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $request->get_json_params() ?: $request->get_params();
        $token  = sanitize_text_field((string) ($request->get_header('x_vps_token') ?? ($params['token'] ?? '')));

        $saved = get_option(self::SETTINGS_OPTION, []);
        if (!is_array($saved)) {
            $saved = [];
        }

        $evoKey     = defined('CBA_EVOLUTION_API_KEY') ? (string) CBA_EVOLUTION_API_KEY : (string) ($saved['evolution_api_key'] ?? '');
        $validToken = (defined('CBA_VPS_SYNC_TOKEN') && (string) CBA_VPS_SYNC_TOKEN !== '')
            ? (string) CBA_VPS_SYNC_TOKEN
            : $evoKey;

        if ($validToken === '' || !hash_equals($validToken, $token)) {
            return $this->error('cba_unauthorized_token', 'Token di sincronizzazione non valido o non configurato.', 401);
        }

        $detectedIp = $this->detectValidIp((string) ($params['ip'] ?? ''));
        if ($detectedIp === null) {
            return $this->error('cba_invalid_ip', 'Impossibile rilevare o validare l\'indirizzo IP.', 400);
        }

        $port = absint($params['port'] ?? 8080);
        if ($port <= 0 || $port > 65535) {
            $port = 8080;
        }

        $scheme      = (!empty($params['ssl']) || $port === 443) ? 'https' : 'http';
        $newUrl      = "{$scheme}://{$detectedIp}:{$port}";
        $currentUrl  = (string) ($saved['evolution_server_url'] ?? '');
        $currentHost = (string) wp_parse_url($currentUrl, PHP_URL_HOST);

        if ($currentHost === $detectedIp && $currentUrl === $newUrl) {
            return $this->success([
                'status'  => 'unchanged',
                'ip'      => $detectedIp,
                'url'     => $newUrl,
                'message' => 'L\'indirizzo IP della VPS è già allineato.',
            ]);
        }

        $saved['evolution_server_url'] = $newUrl;
        update_option(self::SETTINGS_OPTION, $saved, true);

        $body = "Il nuovo IP della VPS WhatsApp è {$detectedIp}. URL Evolution API aggiornato a {$newUrl}.";

        WebPushService::sendToTeam([
            'title' => '⚡ IP VPS WhatsApp Aggiornato',
            'body'  => $body,
            'url'   => home_url('/app/manage-shop'),
            'tag'   => 'cba-vps-sync-' . time(),
        ]);

        $adminEmail = get_option('admin_email');
        if (is_string($adminEmail) && is_email($adminEmail)) {
            wp_mail($adminEmail, '[DoubleStyle] IP VPS WhatsApp Aggiornato Automaticamente', "Ciao,\n\n{$body}\n\nSaluti,\nDoubleStyle App");
        }

        return $this->success([
            'status'  => 'updated',
            'old_ip'  => $currentHost,
            'new_ip'  => $detectedIp,
            'url'     => $newUrl,
            'message' => 'Indirizzo IP della VPS aggiornato con successo!',
        ]);
    }

    public function getEvolutionManagerStatus(): \WP_REST_Response|\WP_Error
    {
        $evo = $this->requireEvolutionConfig();
        if (is_wp_error($evo)) {
            return $evo;
        }
        [$serverUrl, $instanceName, $apiKey] = $evo;

        $stateRes = $this->evolutionRequest('GET', "{$serverUrl}/instance/connectionState/" . rawurlencode($instanceName), $apiKey, 10);
        if (is_wp_error($stateRes)) {
            return $stateRes;
        }
        [$stateCode, $stateBody] = $stateRes;

        $state        = (string) ($stateBody['instance']['state'] ?? 'unknown');
        $instanceInfo = null;

        $fetchRes = wp_remote_get(
            sprintf('%s/instance/fetchInstances?instanceName=%s', $serverUrl, rawurlencode($instanceName)),
            ['timeout' => 10, 'headers' => ['apikey' => $apiKey]]
        );
        if (!is_wp_error($fetchRes) && (int) wp_remote_retrieve_response_code($fetchRes) === 200) {
            $fetchBody = json_decode(wp_remote_retrieve_body($fetchRes), true);
            $first     = is_array($fetchBody) ? ($fetchBody[0] ?? $fetchBody) : null;
            if (is_array($first)) {
                $instanceInfo = [
                    'profile_name' => (string) ($first['profileName'] ?? ($first['instance']['profileName'] ?? '')),
                    'owner_jid'    => (string) ($first['ownerJid'] ?? ($first['instance']['owner'] ?? '')),
                    'status'       => (string) ($first['connectionStatus'] ?? ($first['instance']['status'] ?? $state)),
                ];
            }
        }

        return $this->success([
            'server_url'    => $serverUrl,
            'instance_name' => $instanceName,
            'http_code'     => $stateCode,
            'state'         => $state,
            'instance_info' => $instanceInfo,
        ]);
    }

    public function handleEvolutionManagerAction(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $evo = $this->requireEvolutionConfig();
        if (is_wp_error($evo)) {
            return $evo;
        }
        [$serverUrl, $instanceName, $apiKey] = $evo;

        $action = sanitize_key((string) ($params['action'] ?? ''));
        if ($action === 'test') {
            $res = WhatsAppService::testConnection(true);
            return $res['success']
                ? $this->success($res)
                : $this->error('cba_evo_test_failed', $res['message'], 400, $res);
        }

        $encodedInst = rawurlencode($instanceName);
        $phone       = WhatsAppService::normalizePhone((string) ($params['phone'] ?? ''));
        $connectUrl  = "{$serverUrl}/instance/connect/{$encodedInst}";
        if ($phone !== '') {
            $connectUrl = add_query_arg('number', $phone, $connectUrl);
        }

        if ($action === 'connect' || $action === 'pairing_code' || $action === 'change_number') {
            if ($action === 'change_number' || !empty($params['logout_first'])) {
                wp_remote_request("{$serverUrl}/instance/logout/{$encodedInst}", [
                    'method'  => 'DELETE',
                    'timeout' => 15,
                    'headers' => ['apikey' => $apiKey],
                ]);
                sleep(1);
            }
            $res = $this->evolutionRequest('GET', $connectUrl, $apiKey);
        } elseif ($action === 'restart') {
            $res = $this->evolutionRequest('PUT', "{$serverUrl}/instance/restart/{$encodedInst}", $apiKey);
        } elseif ($action === 'logout') {
            $res = $this->evolutionRequest('DELETE', "{$serverUrl}/instance/logout/{$encodedInst}", $apiKey);
        } else {
            return $this->error('cba_invalid_action', 'Azione non valida.', 400);
        }

        if (is_wp_error($res)) {
            return $res;
        }

        return $this->success([
            'action' => $action,
            'result' => $res[1],
        ]);
    }

    public function getEvolutionGroups(): \WP_REST_Response|\WP_Error
    {
        $evo = $this->requireEvolutionConfig();
        if (is_wp_error($evo)) {
            return $evo;
        }
        [$serverUrl, $instanceName, $apiKey, $config] = $evo;

        $res = $this->evolutionRequest(
            'GET',
            sprintf('%s/group/fetchAllGroups/%s?getParticipants=false', $serverUrl, rawurlencode($instanceName)),
            $apiKey,
            20
        );
        if (is_wp_error($res)) {
            return $res;
        }

        $groups = [];
        foreach ($res[1] as $g) {
            if (!is_array($g) || empty($g['id'])) {
                continue;
            }
            $groups[] = [
                'id'      => (string) $g['id'],
                'subject' => (string) ($g['subject'] ?? $g['id']),
                'size'    => (int) ($g['size'] ?? 0),
            ];
        }

        usort($groups, static fn(array $a, array $b): int => strcasecmp($a['subject'], $b['subject']));

        return $this->success([
            'groups'            => $groups,
            'current_recipient' => (string) ($config['team_recipient'] ?? ''),
        ]);
    }

    public function saveEvolutionTeamRecipient(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $recipient = sanitize_text_field((string) ($params['recipient'] ?? ''));
        $saved     = get_option(self::SETTINGS_OPTION, []);
        if (!is_array($saved)) {
            $saved = [];
        }

        $saved['whatsapp_team_recipient'] = $recipient;
        $saved['ultramsg_team_recipient'] = $recipient;
        update_option(self::SETTINGS_OPTION, $saved, true);

        return $this->success([
            'recipient' => $recipient,
            'message'   => 'Gruppo staff salvato con successo!',
        ]);
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: array<string, mixed>}|\WP_Error
     */
    private function requireEvolutionConfig(): array|\WP_Error
    {
        $config       = WhatsAppService::getConfig();
        $serverUrl    = rtrim((string) ($config['evolution_server_url'] ?? ''), '/');
        $instanceName = (string) ($config['evolution_instance_name'] ?? '');
        $apiKey       = (string) ($config['evolution_api_key'] ?? '');

        if ($serverUrl === '' || $instanceName === '' || $apiKey === '') {
            return $this->error('cba_evo_not_configured', 'Configurazione Evolution API incompleta in Gestione Negozio.', 400);
        }

        return [$serverUrl, $instanceName, $apiKey, $config];
    }

    /**
     * @return array{0: int, 1: array<string, mixed>}|\WP_Error
     */
    private function evolutionRequest(string $method, string $url, string $apiKey, int $timeout = 15): array|\WP_Error
    {
        $res = wp_remote_request($url, [
            'method'  => $method,
            'timeout' => $timeout,
            'headers' => ['apikey' => $apiKey],
        ]);

        if (is_wp_error($res)) {
            return $this->error('cba_evo_request_failed', 'Impossibile raggiungere la VPS: ' . $res->get_error_message(), 502);
        }

        $code = (int) wp_remote_retrieve_response_code($res);
        $body = json_decode(wp_remote_retrieve_body($res), true);

        if ($code < 200 || $code >= 300) {
            $rawMsg = $body['response']['message'] ?? $body['message'] ?? 'Errore Evolution API';
            $errMsg = is_array($rawMsg) ? implode(', ', array_map('strval', $rawMsg)) : (string) $rawMsg;
            return $this->error('cba_evo_http_error', "HTTP {$code}: {$errMsg}", 400);
        }

        return [$code, is_array($body) ? $body : []];
    }

    private function detectValidIp(string $inputIp): ?string
    {
        $cleanInput = sanitize_text_field($inputIp);
        if ($cleanInput !== '' && filter_var($cleanInput, FILTER_VALIDATE_IP)) {
            return $cleanInput;
        }

        $clientIp = sanitize_text_field((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? ''))));
        if (str_contains($clientIp, ',')) {
            $clientIp = trim(explode(',', $clientIp)[0]);
        }

        return filter_var($clientIp, FILTER_VALIDATE_IP) ? $clientIp : null;
    }
}
