<?php

declare(strict_types=1);

namespace CoreBusinessApp\Modules\Auth;

use CoreBusinessApp\Core\BootstrapEndpoint;
use CoreBusinessApp\Core\RestController;
use CoreBusinessApp\Core\Roles;
use CoreBusinessApp\Modules\Notifications\WhatsAppService;

if (!defined('ABSPATH')) {
    exit;
}

final class AuthController extends RestController
{
    public static function init(): void
    {
        $instance = new self();
        add_action('rest_api_init', [$instance, 'registerRoutes']);
        add_action('set_logged_in_cookie', [$instance, 'syncLoggedInCookie'], 10, 1);
        add_action('clear_auth_cookie', [$instance, 'clearLoggedInCookie']);
    }

    public function syncLoggedInCookie(string $loggedInCookie): void
    {
        $_COOKIE[LOGGED_IN_COOKIE] = $loggedInCookie;
    }

    public function clearLoggedInCookie(): void
    {
        unset($_COOKIE[LOGGED_IN_COOKIE]);
    }

    public function registerRoutes(): void
    {
        $publicPost = static fn(string $route, array $cb) => register_rest_route(self::REST_NAMESPACE, $route, [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => $cb,
            'permission_callback' => '__return_true',
        ]);

        $publicPost('/auth/login', [$this, 'handleLogin']);
        $publicPost('/auth/identify', [$this, 'handleIdentify']);
        $publicPost('/auth/register', [$this, 'handleRegister']);
        $publicPost('/auth/verify-whatsapp-otp', [$this, 'handleVerifyWhatsAppOtp']);
        $publicPost('/auth/resend-whatsapp-otp', [$this, 'handleResendWhatsAppOtp']);
        $publicPost('/auth/activate', [$this, 'handleActivate']);
        $publicPost('/auth/complete-first-access', [$this, 'handleCompleteFirstAccess']);
        $publicPost('/auth/request-login-otp', [$this, 'handleRequestLoginOtp']);
        $publicPost('/auth/logout', [$this, 'handleLogout']);

        register_rest_route(self::REST_NAMESPACE, '/auth/profile', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'handleUpdateProfile'],
            'permission_callback' => static fn(): bool => is_user_logged_in(),
        ]);

        register_rest_route(self::REST_NAMESPACE, '/auth/password', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'handleChangePassword'],
            'permission_callback' => static fn(): bool => is_user_logged_in(),
        ]);
    }

    public function handleIdentify(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $identifier = sanitize_text_field((string) ($params['identifier'] ?? ''));
        if ($identifier === '') {
            return $this->error('cba_missing_fields', 'Inserisci il tuo numero di cellulare.', 400);
        }

        $loginName = $this->resolveLoginIdentifier($identifier);
        $user      = $loginName ? get_user_by('login', $loginName) : null;
        if (!$user instanceof \WP_User) {
            return $this->error('cba_user_not_found', 'Nessun profilo trovato con questo numero.', 404);
        }

        $status    = (string) get_user_meta($user->ID, 'cba_account_status', true);
        $authMode  = (string) get_user_meta($user->ID, 'cba_auth_mode', true);
        $firstName = (string) ($user->first_name ?: $user->display_name);

        if ($status === 'invited') {
            return $this->success([
                'mode'       => 'first_access_otp',
                'first_name' => $firstName,
                'identifier' => $identifier,
            ]);
        }

        if ($authMode === 'otp') {
            $lastSent = (int) get_user_meta($user->ID, 'cba_whatsapp_otp_sent_at', true);
            if (time() - $lastSent >= 60) {
                $phone   = (string) get_user_meta($user->ID, 'cba_phone', true);
                $otpCode = $this->storeWhatsAppOtp($user->ID, 4);
                if (!WhatsAppService::sendLoginOtpMessage($phone, $firstName, $otpCode)) {
                    return $this->error('cba_whatsapp_send_failed', 'Impossibile inviare il codice OTP su WhatsApp in questo momento.', 502);
                }
            }

            return $this->success([
                'mode'       => 'login_otp',
                'first_name' => $firstName,
                'identifier' => $identifier,
            ]);
        }

        return $this->success([
            'mode'       => 'password',
            'first_name' => $firstName,
            'identifier' => $identifier,
        ]);
    }

    public function handleLogin(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $identifier = sanitize_text_field((string) ($params['identifier'] ?? ''));
        $password   = (string) ($params['password'] ?? '');
        $remember   = !empty($params['remember']);

        if ($identifier === '' || $password === '') {
            return $this->error('cba_missing_fields', 'Inserisci email o telefono e password (o codice a 4 cifre).', 400);
        }

        $loginName = $this->resolveLoginIdentifier($identifier);
        if ($loginName === null) {
            return $this->error('cba_invalid_credentials', 'Credenziali non valide.', 401);
        }

        $ipKey   = 'login_ip_' . $this->getClientIp();
        $userKey = 'login_user_' . $loginName;
        if ($err = ($this->checkAuthRateLimit($userKey) ?? $this->checkAuthRateLimit($ipKey))) {
            return $err;
        }

        $candidateUser = get_user_by('login', $loginName);
        if ($candidateUser instanceof \WP_User) {
            $candidateStatus = (string) get_user_meta($candidateUser->ID, 'cba_account_status', true);
            $authMode        = (string) get_user_meta($candidateUser->ID, 'cba_auth_mode', true);

            if ($candidateStatus === 'invited') {
                return $this->handleInvitedLogin($candidateUser, $password, $userKey, $ipKey);
            }

            if ($authMode === 'otp' && preg_match('/^\d{4,6}$/', trim($password))) {
                return $this->handleOtpLogin($candidateUser, trim($password), $userKey, $ipKey);
            }
        }

        $user = wp_signon([
            'user_login'    => $loginName,
            'user_password' => $password,
            'remember'      => $remember,
        ], is_ssl());

        if (is_wp_error($user)) {
            $this->recordAuthFailure($userKey);
            $this->recordAuthFailure($ipKey);
            return $this->error('cba_invalid_credentials', 'Credenziali non valide.', 401);
        }

        $this->clearAuthRateLimit($userKey);
        $this->clearAuthRateLimit($ipKey);

        $status = (string) get_user_meta($user->ID, 'cba_account_status', true);
        if ($status === 'pending_whatsapp') {
            wp_logout();
            wp_set_current_user(0);

            $phone   = (string) get_user_meta($user->ID, 'cba_phone', true);
            $otpCode = $this->storeWhatsAppOtp($user->ID, 6);
            WhatsAppService::sendOtpMessage($phone, (string) $user->first_name, $otpCode);

            return $this->error('cba_pending_whatsapp_verification', 'Devi verificare il tuo account con il codice inviato su WhatsApp.', 403, [
                'user_id'    => $user->ID,
                'phone'      => $phone,
                'first_name' => (string) $user->first_name,
            ]);
        }

        wp_set_current_user($user->ID);
        return $this->success($this->buildFreshSession($user));
    }

    public function handleRegister(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $firstName = sanitize_text_field((string) ($params['first_name'] ?? ''));
        $lastName  = sanitize_text_field((string) ($params['last_name'] ?? ''));
        $phoneRaw  = sanitize_text_field((string) ($params['phone'] ?? ''));
        $emailRaw  = sanitize_email((string) ($params['email'] ?? ''));
        $password  = (string) ($params['password'] ?? '');

        if ($firstName === '' || $lastName === '' || $phoneRaw === '' || $password === '') {
            return $this->error('cba_missing_fields', 'Nome, cognome, cellulare e password sono obbligatori.', 400);
        }

        if (strlen($password) < 8) {
            return $this->error('cba_weak_password', 'La password deve contenere almeno 8 caratteri.', 400);
        }

        $phone = $this->normalizePhone($phoneRaw);
        if (strlen($phone) < 8) {
            return $this->error('cba_invalid_phone', 'Numero di telefono non valido.', 400);
        }

        $existingUser = $this->findUserByPhone($phone);
        if ($existingUser instanceof \WP_User && (string) get_user_meta($existingUser->ID, 'cba_account_status', true) === 'active') {
            return $this->error('cba_phone_exists', 'Questo numero WhatsApp è già registrato. Accedi con le tue credenziali.', 409);
        }

        $emailCheck = $this->validateOptionalEmail($emailRaw, $existingUser?->ID ?? 0);
        if (is_wp_error($emailCheck)) {
            return $emailCheck;
        }
        [$email, $hasRealEmail] = $emailCheck;

        if ($existingUser instanceof \WP_User) {
            $userId = $existingUser->ID;
            wp_set_password($password, $userId);
            wp_update_user([
                'ID'           => $userId,
                'first_name'   => $firstName,
                'last_name'    => $lastName,
                'display_name' => trim($firstName . ' ' . $lastName),
                'user_email'   => $email,
            ]);
            update_user_meta($userId, 'cba_has_real_email', $hasRealEmail ? '1' : '0');
        } else {
            $userId = wp_insert_user([
                'user_login'   => $this->generateUniqueUsername($firstName . '.' . $lastName),
                'user_pass'    => $password,
                'user_email'   => $email,
                'first_name'   => $firstName,
                'last_name'    => $lastName,
                'display_name' => trim($firstName . ' ' . $lastName),
                'role'         => Roles::ROLE_CLIENT,
            ]);
            if (is_wp_error($userId)) {
                return $this->error('cba_register_failed', $userId->get_error_message(), 400);
            }

            update_user_meta($userId, 'cba_phone', $phone);
            update_user_meta($userId, 'cba_has_real_email', $hasRealEmail ? '1' : '0');
            update_user_meta($userId, 'cba_client_code', sprintf('CLI-%04d', $userId));
        }

        update_user_meta($userId, 'cba_marketing_consent', !empty($params['marketing_consent']) ? '1' : '0');
        update_user_meta($userId, 'cba_account_status', 'pending_whatsapp');

        $otpCode = $this->storeWhatsAppOtp($userId, 6);
        $sent    = WhatsAppService::sendOtpMessage($phone, $firstName, $otpCode);

        return $this->success([
            'status'     => 'pending_verification',
            'user_id'    => $userId,
            'phone'      => $phone,
            'first_name' => $firstName,
            'message'    => 'Ti abbiamo inviato un codice di verifica su WhatsApp!',
            'otp_sent'   => $sent,
        ], 200);
    }

    public function handleVerifyWhatsAppOtp(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $otp = trim((string) ($params['otp'] ?? ''));
        if ($otp === '') {
            return $this->error('cba_missing_otp', 'Inserisci il codice di verifica a 6 cifre.', 400);
        }

        $user = $this->resolveUserByIdOrPhone($params);
        if (!$user instanceof \WP_User) {
            return $this->error('cba_user_not_found', 'Profilo cliente non trovato.', 404);
        }

        $rlKey = 'verify_otp_' . $user->ID;
        if ($err = $this->checkAuthRateLimit($rlKey)) {
            return $err;
        }

        $savedHash = (string) get_user_meta($user->ID, 'cba_whatsapp_otp_hash', true);
        $expires   = (int) get_user_meta($user->ID, 'cba_whatsapp_otp_expires', true);
        if ($savedHash === '' || $expires < time()) {
            return $this->error('cba_otp_expired', 'Il codice di verifica è scaduto. Richiedine uno nuovo.', 400);
        }

        if (!hash_equals($savedHash, hash('sha256', $otp))) {
            $this->recordAuthFailure($rlKey);
            return $this->error('cba_otp_invalid', 'Codice di verifica non corretto. Controlla il messaggio su WhatsApp.', 400);
        }

        $this->clearAuthRateLimit($rlKey);
        update_user_meta($user->ID, 'cba_account_status', 'active');
        $this->clearWhatsAppOtpMeta($user->ID);

        $phone = (string) get_user_meta($user->ID, 'cba_phone', true);
        WhatsAppService::sendWelcomeMessage($phone, (string) $user->first_name);
        WhatsAppService::notifyTeamClientRegistered(
            trim((string) $user->display_name ?: (string) $user->first_name),
            $phone,
            'password'
        );

        do_action('cba_client_registered', $user->ID, (string) get_user_meta($user->ID, 'cba_marketing_consent', true) === '1');

        return $this->success($this->signInAndBuildSession($user));
    }

    public function handleResendWhatsAppOtp(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $user = $this->resolveUserByIdOrPhone($params);
        if (!$user instanceof \WP_User) {
            return $this->error('cba_user_not_found', 'Profilo cliente non trovato.', 404);
        }

        $lastSent = (int) get_user_meta($user->ID, 'cba_whatsapp_otp_sent_at', true);
        if (time() - $lastSent < 60) {
            return $this->error('cba_otp_rate_limited', sprintf('Attendi %d secondi prima di richiedere un nuovo codice.', 60 - (time() - $lastSent)), 429);
        }

        $phone   = (string) get_user_meta($user->ID, 'cba_phone', true);
        $otpCode = $this->storeWhatsAppOtp($user->ID, 6);
        WhatsAppService::sendOtpMessage($phone, (string) $user->first_name, $otpCode);

        return $this->success(['message' => 'Nuovo codice inviato su WhatsApp!']);
    }

    public function handleCompleteFirstAccess(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $userId     = absint($params['user_id'] ?? 0);
        $setupToken = sanitize_text_field((string) ($params['setup_token'] ?? ''));
        $authMode   = sanitize_key((string) ($params['auth_mode'] ?? 'password'));
        $password   = (string) ($params['password'] ?? '');
        $email      = sanitize_email((string) ($params['email'] ?? ''));

        if ($userId <= 0 || $setupToken === '') {
            return $this->error('cba_invalid_setup', 'Sessione di primo accesso non valida.', 400);
        }
        if (!in_array($authMode, ['password', 'otp'], true)) {
            return $this->error('cba_invalid_auth_mode', 'Modalità di accesso non valida.', 400);
        }

        $user = get_user_by('id', $userId);
        if (!$user instanceof \WP_User) {
            return $this->error('cba_user_not_found', 'Profilo cliente non trovato.', 404);
        }

        $savedHash = (string) get_user_meta($user->ID, 'cba_first_access_setup_hash', true);
        $expires   = (int) get_user_meta($user->ID, 'cba_first_access_setup_expires', true);
        if ($savedHash === '' || $expires < time() || !hash_equals($savedHash, hash('sha256', $setupToken))) {
            return $this->error('cba_expired_setup', 'Sessione scaduta. Ripeti il primo accesso con il codice OTP.', 410);
        }

        if ($authMode === 'password') {
            if (strlen($password) < 8) {
                return $this->error('cba_weak_password', 'La password deve contenere almeno 8 caratteri.', 400);
            }
            wp_set_password($password, $user->ID);
        }

        if ($email !== '') {
            $emailRes = $this->applyValidatedUserEmail($user->ID, $email);
            if (is_wp_error($emailRes)) {
                return $emailRes;
            }
        }

        update_user_meta($user->ID, 'cba_auth_mode', $authMode);
        update_user_meta($user->ID, 'cba_account_status', 'active');
        delete_user_meta($user->ID, 'cba_first_access_otp_hash');
        delete_user_meta($user->ID, 'cba_first_access_otp_expires');
        delete_user_meta($user->ID, 'cba_first_access_setup_hash');
        delete_user_meta($user->ID, 'cba_first_access_setup_expires');

        $freshUser = get_user_by('id', $user->ID);
        if (!$freshUser instanceof \WP_User) {
            return $this->error('cba_user_load_failed', 'Errore durante l\'accesso.', 500);
        }

        $phone    = (string) get_user_meta($freshUser->ID, 'cba_phone', true);
        $fullName = trim((string) $freshUser->first_name . ' ' . (string) $freshUser->last_name) ?: (string) $freshUser->display_name;
        WhatsAppService::notifyTeamClientRegistered($fullName, $phone, $authMode);

        return $this->success($this->signInAndBuildSession($freshUser));
    }

    public function handleRequestLoginOtp(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $identifier = sanitize_text_field((string) ($params['identifier'] ?? ''));
        if ($identifier === '') {
            return $this->error('cba_missing_fields', 'Inserisci il tuo numero di cellulare WhatsApp.', 400);
        }

        $loginName = $this->resolveLoginIdentifier($identifier);
        $user      = $loginName ? get_user_by('login', $loginName) : null;
        if (!$user instanceof \WP_User) {
            return $this->error('cba_user_not_found', 'Nessun profilo trovato con questo numero.', 404);
        }

        if ((string) get_user_meta($user->ID, 'cba_account_status', true) === 'invited') {
            return $this->error('cba_first_access_required', 'Inserisci il codice OTP a 4 cifre ricevuto su WhatsApp nel campo password per completare il primo accesso.', 400);
        }

        $lastSent = (int) get_user_meta($user->ID, 'cba_whatsapp_otp_sent_at', true);
        if (time() - $lastSent < 60) {
            return $this->error('cba_otp_rate_limited', sprintf('Attendi %d secondi prima di richiedere un nuovo codice.', 60 - (time() - $lastSent)), 429);
        }

        $phone   = (string) get_user_meta($user->ID, 'cba_phone', true);
        $otpCode = $this->storeWhatsAppOtp($user->ID, 4);
        $sent    = WhatsAppService::sendLoginOtpMessage($phone, (string) ($user->first_name ?: $user->display_name), $otpCode);

        if (!$sent) {
            return $this->error('cba_whatsapp_send_failed', 'Impossibile inviare il codice OTP su WhatsApp in questo momento.', 502);
        }

        return $this->success([
            'user_id'    => $user->ID,
            'phone'      => $phone,
            'first_name' => (string) $user->first_name,
            'message'    => 'Codice OTP inviato su WhatsApp!',
        ]);
    }

    public function handleActivate(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $rawToken = sanitize_text_field((string) ($params['token'] ?? ''));
        $password = (string) ($params['password'] ?? '');
        $email    = sanitize_email((string) ($params['email'] ?? ''));

        if ($rawToken === '' || $password === '') {
            return $this->error('cba_missing_fields', 'Token mancante o password non inserita.', 400);
        }
        if (strlen($password) < 8) {
            return $this->error('cba_weak_password', 'La password deve avere almeno 8 caratteri.', 400);
        }

        $users = get_users([
            'meta_key'   => 'cba_activation_token_hash',
            'meta_value' => hash('sha256', $rawToken),
            'number'     => 1,
        ]);

        if (empty($users) || !$users[0] instanceof \WP_User) {
            return $this->error('cba_invalid_token', 'Il link di attivazione non è valido o è già stato utilizzato.', 400);
        }

        $user    = $users[0];
        $expires = (int) get_user_meta($user->ID, 'cba_activation_expires', true);
        if ($expires < time()) {
            return $this->error('cba_expired_token', 'Il link di attivazione è scaduto. Chiedi al salone un nuovo invito.', 410);
        }

        if ($email !== '') {
            $emailRes = $this->applyValidatedUserEmail($user->ID, $email);
            if (is_wp_error($emailRes)) {
                return $emailRes;
            }
        }

        wp_set_password($password, $user->ID);
        delete_user_meta($user->ID, 'cba_activation_token_hash');
        delete_user_meta($user->ID, 'cba_activation_expires');
        update_user_meta($user->ID, 'cba_account_status', 'active');

        $freshUser = get_user_by('id', $user->ID);
        if (!$freshUser instanceof \WP_User) {
            return $this->error('cba_user_load_failed', 'Errore durante l\'accesso.', 500);
        }

        return $this->success($this->signInAndBuildSession($freshUser));
    }

    public function handleLogout(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $nonceCheck = $this->verifyNonce($request);
        if (is_wp_error($nonceCheck)) {
            return $nonceCheck;
        }

        wp_logout();
        wp_set_current_user(0);

        return $this->success([
            'authenticated' => false,
            'nonce'         => wp_create_nonce('wp_rest'),
            'user'          => null,
            'nav'           => [],
        ]);
    }

    public function handleUpdateProfile(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $userId    = get_current_user_id();
        $firstName = sanitize_text_field((string) ($params['first_name'] ?? ''));
        $lastName  = sanitize_text_field((string) ($params['last_name'] ?? ''));
        $phoneRaw  = sanitize_text_field((string) ($params['phone'] ?? ''));
        $email     = sanitize_email((string) ($params['email'] ?? ''));

        if ($firstName === '' || $phoneRaw === '') {
            return $this->error('cba_missing_fields', 'Nome e numero di telefono sono obbligatori.', 400);
        }

        $phone = $this->normalizePhone($phoneRaw);
        if (strlen($phone) < 8) {
            return $this->error('cba_invalid_phone', 'Numero di telefono non valido.', 400);
        }

        $phoneOwner = $this->findUserByPhone($phone);
        if ($phoneOwner instanceof \WP_User && $phoneOwner->ID !== $userId) {
            return $this->error('cba_phone_exists', 'Numero di telefono già in uso su un altro account.', 409);
        }

        $updateData = [
            'ID'           => $userId,
            'first_name'   => $firstName,
            'last_name'    => $lastName,
            'display_name' => trim($firstName . ' ' . $lastName),
        ];

        if ($email !== '') {
            $emailRes = $this->validateRealEmail($email, $userId);
            if (is_wp_error($emailRes)) {
                return $emailRes;
            }
            $updateData['user_email'] = $email;
            update_user_meta($userId, 'cba_has_real_email', '1');
        }

        $res = wp_update_user($updateData);
        if (is_wp_error($res)) {
            return $this->error('cba_update_failed', $res->get_error_message(), 400);
        }

        update_user_meta($userId, 'cba_phone', $phone);
        if (array_key_exists('marketing_consent', $params)) {
            update_user_meta($userId, 'cba_marketing_consent', !empty($params['marketing_consent']) ? '1' : '0');
        }

        $updatedUser = get_user_by('id', $userId);
        if (!$updatedUser instanceof \WP_User) {
            return $this->error('cba_user_load_failed', 'Errore caricamento profilo.', 500);
        }

        return $this->success(BootstrapEndpoint::buildSessionPayload($updatedUser));
    }

    public function handleChangePassword(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $params = $this->parseNonceAndParams($request);
        if (is_wp_error($params)) {
            return $params;
        }

        $currentPassword = (string) ($params['current_password'] ?? '');
        $newPassword     = (string) ($params['new_password'] ?? '');

        if ($currentPassword === '' || $newPassword === '') {
            return $this->error('cba_missing_fields', 'Inserisci la password attuale e quella nuova.', 400);
        }
        if (strlen($newPassword) < 8) {
            return $this->error('cba_weak_password', 'La nuova password deve avere almeno 8 caratteri.', 400);
        }

        $user = wp_get_current_user();
        if (!wp_check_password($currentPassword, $user->user_pass, $user->ID)) {
            return $this->error('cba_wrong_password', 'La password attuale non è corretta.', 403);
        }

        wp_set_password($newPassword, $user->ID);
        wp_set_current_user($user->ID);
        wp_set_auth_cookie($user->ID, true, is_ssl());

        return $this->success([
            'nonce'   => wp_create_nonce('wp_rest'),
            'message' => 'Password aggiornata con successo.',
        ]);
    }

    private function handleInvitedLogin(\WP_User $user, string $password, string $userKey, string $ipKey): \WP_REST_Response|\WP_Error
    {
        $otpHash    = (string) get_user_meta($user->ID, 'cba_first_access_otp_hash', true);
        $otpExpires = (int) get_user_meta($user->ID, 'cba_first_access_otp_expires', true);
        $cleanOtp   = trim($password);

        if ($otpHash === '' || $otpExpires < time()) {
            return $this->error('cba_otp_expired', 'Codice di primo accesso non ancora inviato o scaduto. Chiedi al salone di inviarti l\'accesso.', 403);
        }

        if (!hash_equals($otpHash, hash('sha256', $cleanOtp))) {
            $this->recordAuthFailure($userKey);
            $this->recordAuthFailure($ipKey);
            return $this->error('cba_invalid_credentials', 'Codice OTP a 4 cifre non valido.', 401);
        }

        $this->clearAuthRateLimit($userKey);
        $this->clearAuthRateLimit($ipKey);

        $setupToken = bin2hex(random_bytes(24));
        update_user_meta($user->ID, 'cba_first_access_setup_hash', hash('sha256', $setupToken));
        update_user_meta($user->ID, 'cba_first_access_setup_expires', time() + 900);

        return $this->success([
            'status'      => 'first_access_setup',
            'user_id'     => $user->ID,
            'first_name'  => (string) $user->first_name,
            'phone'       => (string) get_user_meta($user->ID, 'cba_phone', true),
            'setup_token' => $setupToken,
        ]);
    }

    private function handleOtpLogin(\WP_User $user, string $otp, string $userKey, string $ipKey): \WP_REST_Response|\WP_Error
    {
        $otpHash    = (string) get_user_meta($user->ID, 'cba_whatsapp_otp_hash', true);
        $otpExpires = (int) get_user_meta($user->ID, 'cba_whatsapp_otp_expires', true);

        if ($otpHash === '' || $otpExpires < time()) {
            return $this->error('cba_otp_expired', 'Codice OTP scaduto. Richiedi un nuovo codice su WhatsApp.', 401);
        }

        if (!hash_equals($otpHash, hash('sha256', $otp))) {
            $this->recordAuthFailure($userKey);
            $this->recordAuthFailure($ipKey);
            return $this->error('cba_invalid_credentials', 'Codice OTP non corretto.', 401);
        }

        $this->clearAuthRateLimit($userKey);
        $this->clearAuthRateLimit($ipKey);
        $this->clearWhatsAppOtpMeta($user->ID);

        return $this->success($this->signInAndBuildSession($user));
    }

    /**
     * @return array<string, mixed>
     */
    private function signInAndBuildSession(\WP_User $user): array
    {
        wp_set_current_user($user->ID);
        wp_set_auth_cookie($user->ID, true, is_ssl());
        return $this->buildFreshSession($user);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFreshSession(\WP_User $user): array
    {
        $payload          = BootstrapEndpoint::buildSessionPayload($user);
        $payload['nonce'] = wp_create_nonce('wp_rest');
        return $payload;
    }

    private function storeWhatsAppOtp(int $userId, int $digits): string
    {
        $min     = $digits === 4 ? 1000 : 100000;
        $max     = $digits === 4 ? 9999 : 999999;
        $otpCode = (string) wp_rand($min, $max);
        update_user_meta($userId, 'cba_whatsapp_otp_hash', hash('sha256', $otpCode));
        update_user_meta($userId, 'cba_whatsapp_otp_expires', time() + 600);
        update_user_meta($userId, 'cba_whatsapp_otp_sent_at', time());
        return $otpCode;
    }

    private function clearWhatsAppOtpMeta(int $userId): void
    {
        delete_user_meta($userId, 'cba_whatsapp_otp_hash');
        delete_user_meta($userId, 'cba_whatsapp_otp_expires');
        delete_user_meta($userId, 'cba_whatsapp_otp_sent_at');
    }

    /**
     * @param array<string, mixed> $params
     */
    private function resolveUserByIdOrPhone(array $params): ?\WP_User
    {
        $userId   = absint($params['user_id'] ?? 0);
        $phoneRaw = sanitize_text_field((string) ($params['phone'] ?? ''));

        if ($userId > 0) {
            $user = get_user_by('id', $userId);
            return $user instanceof \WP_User ? $user : null;
        }
        if ($phoneRaw !== '') {
            return $this->findUserByPhone($this->normalizePhone($phoneRaw));
        }
        return null;
    }

    /**
     * @return array{0: string, 1: bool}|\WP_Error
     */
    private function validateOptionalEmail(string $emailRaw, int $excludeUserId): array|\WP_Error
    {
        if ($emailRaw === '') {
            return ['cliente.' . time() . '.' . wp_rand(1000, 9999) . '@local.invalid', false];
        }
        $check = $this->validateRealEmail($emailRaw, $excludeUserId);
        return is_wp_error($check) ? $check : [$emailRaw, true];
    }

    private function validateRealEmail(string $email, int $excludeUserId): true|\WP_Error
    {
        if (!is_email($email)) {
            return $this->error('cba_invalid_email', 'Indirizzo email non valido.', 400);
        }
        $ownerId = email_exists($email);
        if ($ownerId && (int) $ownerId !== $excludeUserId) {
            return $this->error('cba_email_exists', 'Questa email è già associata a un altro account.', 409);
        }
        return true;
    }

    private function applyValidatedUserEmail(int $userId, string $email): true|\WP_Error
    {
        $check = $this->validateRealEmail($email, $userId);
        if (is_wp_error($check)) {
            return $check;
        }
        wp_update_user(['ID' => $userId, 'user_email' => $email]);
        update_user_meta($userId, 'cba_has_real_email', '1');
        return true;
    }

    private function resolveLoginIdentifier(string $identifier): ?string
    {
        if (is_email($identifier)) {
            $user = get_user_by('email', $identifier);
            return $user instanceof \WP_User ? $user->user_login : null;
        }

        $normalizedPhone = $this->normalizePhone($identifier);
        if (strlen($normalizedPhone) >= 8) {
            $userByPhone = $this->findUserByPhone($normalizedPhone);
            if ($userByPhone instanceof \WP_User) {
                return $userByPhone->user_login;
            }
        }

        $userByLogin = get_user_by('login', $identifier);
        return $userByLogin instanceof \WP_User ? $userByLogin->user_login : null;
    }

    private function getClientIp(): string
    {
        $ip = sanitize_text_field((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')));
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    private function checkAuthRateLimit(string $key, int $maxAttempts = 5): ?\WP_Error
    {
        if ((int) get_transient('cba_rl_' . md5($key)) >= $maxAttempts) {
            return $this->error('cba_rate_limited', 'Troppi tentativi errati. Riprova tra 15 minuti.', 429);
        }
        return null;
    }

    private function recordAuthFailure(string $key, int $windowSeconds = 900): void
    {
        $tKey = 'cba_rl_' . md5($key);
        set_transient($tKey, (int) get_transient($tKey) + 1, $windowSeconds);
    }

    private function clearAuthRateLimit(string $key): void
    {
        delete_transient('cba_rl_' . md5($key));
    }
}
