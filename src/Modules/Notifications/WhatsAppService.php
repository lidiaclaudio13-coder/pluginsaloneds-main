<?php

declare(strict_types=1);

namespace CoreBusinessApp\Modules\Notifications;

use CoreBusinessApp\Core\Pwa;
use CoreBusinessApp\Core\RestController;

if (!defined('ABSPATH')) {
    exit;
}

final class WhatsAppService
{
    public static function init(): void
    {
        add_action('cba_booking_created', [self::class, 'notifyTeamNewBooking'], 10, 1);
        add_action('cba_booking_status_changed', [self::class, 'notifyClientStatusChanged'], 10, 3);
        add_action('cba_booking_updated', [self::class, 'notifyClientBookingUpdated'], 10, 2);
    }

    /**
     * @param array<string, mixed> $booking
     */
    public static function notifyTeamNewBooking(array $booking): void
    {
        $clientNote = sanitize_text_field((string) ($booking['client_note'] ?? ''));
        $message    = sprintf(
            "🔔 *NUOVA RICHIESTA DI PRENOTAZIONE*\n\n" .
            "👤 *Cliente:* %s\n📞 *Telefono:* %s\n💇‍♀️ *Trattamento:* %s\n" .
            "🗓️ *Data e Ora:* %s alle ore %s\n✂️ *Operatrice:* %s\n%s\n👉 *Apri l'app per confermare o assegnare:* %s",
            sanitize_text_field((string) ($booking['client_name'] ?? 'Cliente')),
            sanitize_text_field((string) ($booking['client_phone'] ?? 'Non specificato')),
            sanitize_text_field((string) ($booking['service_name'] ?? 'Servizio')),
            self::formatDateItalian((string) ($booking['booking_date'] ?? '')),
            substr((string) ($booking['start_time'] ?? ''), 0, 5),
            sanitize_text_field((string) ($booking['staff_name'] ?? 'Prima disponibile')),
            $clientNote !== '' ? "📝 *Nota Cliente:* \"{$clientNote}\"\n" : '',
            home_url('/app/home')
        );

        self::sendToTeam($message, 'team_new_booking');
    }

    /**
     * @param array<string, mixed> $booking
     */
    public static function notifyClientStatusChanged(array $booking, string $oldStatus, string $newStatus): void
    {
        if ($newStatus === $oldStatus || !in_array($newStatus, ['confirmed', 'cancelled'], true)) {
            return;
        }

        $brand       = Pwa::getBrandConfig();
        $salonName   = (string) ($brand['app_name'] ?? 'Duble Style');
        $clientName  = sanitize_text_field((string) ($booking['client_name'] ?? 'Cliente'));
        $serviceName = sanitize_text_field((string) ($booking['service_name'] ?? 'Trattamento'));
        $staffName   = sanitize_text_field((string) ($booking['staff_name'] ?? 'Staff'));
        $dateIt      = self::formatDateItalian((string) ($booking['booking_date'] ?? ''));
        $time        = substr((string) ($booking['start_time'] ?? ''), 0, 5);

        if ($newStatus === 'confirmed') {
            $message = sprintf(
                "✨ *PRENOTAZIONE CONFERMATA*\n\nCiao %s, il tuo appuntamento presso *%s* è confermato!\n\n" .
                "💇‍♀️ *Trattamento:* %s\n📅 *Quando:* %s alle ore %s\n✂️ *Operatrice:* %s\n\n" .
                "Ti aspettiamo in salone! Puoi consultare i dettagli o gestire la prenotazione qui:\n%s",
                $clientName,
                $salonName,
                $serviceName,
                $dateIt,
                $time,
                $staffName,
                home_url('/app/bookings')
            );
            self::sendToClient((string) ($booking['client_phone'] ?? ''), $message, 'client_confirmed');
            return;
        }

        $message = sprintf(
            "❌ *AGGIORNAMENTO APPUNTAMENTO*\n\nCiao %s, ti informiamo che purtroppo non è stato possibile confermare il tuo appuntamento per *%s* previsto per %s alle ore %s.\n\n" .
            "Puoi selezionare un altro orario o giorno disponibile comodamente dall'app:\n%s\n\n" .
            "Oppure contattaci direttamente su WhatsApp per qualsiasi consiglio!",
            $clientName,
            $serviceName,
            $dateIt,
            $time,
            home_url('/app/book')
        );
        self::sendToClient((string) ($booking['client_phone'] ?? ''), $message, 'client_cancelled');
    }

    /**
     * @param array<string, mixed> $booking
     * @param array<string, mixed> $changes
     */
    public static function notifyClientBookingUpdated(array $booking, array $changes = []): void
    {
        $brand   = Pwa::getBrandConfig();
        $message = sprintf(
            "🗓️ *APPUNTAMENTO MODIFICATO*\n\nCiao %s, ti comunichiamo che il tuo appuntamento presso *%s* è stato aggiornato con i seguenti dettagli:\n\n" .
            "💇‍♀️ *Trattamento:* %s\n📅 *Nuova Data e Ora:* %s alle ore %s\n✂️ *Operatrice:* %s\n\n" .
            "Visualizza i dettagli nella tua area riservata:\n%s",
            sanitize_text_field((string) ($booking['client_name'] ?? 'Cliente')),
            (string) ($brand['app_name'] ?? 'Duble Style'),
            sanitize_text_field((string) ($booking['service_name'] ?? 'Trattamento')),
            self::formatDateItalian((string) ($booking['booking_date'] ?? '')),
            substr((string) ($booking['start_time'] ?? ''), 0, 5),
            sanitize_text_field((string) ($booking['staff_name'] ?? 'Staff')),
            home_url('/app/bookings')
        );

        self::sendToClient((string) ($booking['client_phone'] ?? ''), $message, 'client_updated');
    }

    public static function sendInviteOtpMessage(string $phone, string $firstName, string $otp): bool
    {
        $brand   = Pwa::getBrandConfig();
        $message = sprintf(
            "✨ *BENVENUTA IN %s!* ✨\n\nCiao %s! Il tuo profilo cliente è stato aggiunto.\n\n" .
            "Per effettuare il tuo primo accesso:\n1. Apri il link: %s\n2. Inserisci il tuo numero di cellulare (senza 39)\n3. Inserisci questo codice OTP a 4 cifre:\n\n" .
            "🔑 *%s*\n\nAl primo ingresso potrai scegliere se impostare una password o continuare con il codice OTP.",
            strtoupper((string) ($brand['app_name'] ?? 'Double Style')),
            $firstName !== '' ? $firstName : 'Cliente',
            home_url('/entra'),
            $otp
        );

        return self::sendToClient($phone, $message, 'invite_otp');
    }

    public static function sendLoginOtpMessage(string $phone, string $firstName, string $otp): bool
    {
        $brand   = Pwa::getBrandConfig();
        $message = sprintf(
            "🔑 *CODICE DI ACCESSO %s*\n\nCiao %s! Il tuo codice OTP a 4 cifre per accedere all'app è:\n\n👉 *%s*\n\nValido per 10 minuti.",
            strtoupper((string) ($brand['app_name'] ?? 'Double Style')),
            $firstName !== '' ? $firstName : 'Cliente',
            $otp
        );

        return self::sendToClient($phone, $message, 'login_otp');
    }

    /**
     * @param array<string, mixed>|string $client
     */
    public static function notifyTeamClientRegistered(array|string $client, string $phone = '', string $authMode = 'password'): bool
    {
        if (is_array($client)) {
            $name     = sanitize_text_field((string) ($client['display_name'] ?? 'Cliente'));
            $phone    = sanitize_text_field((string) ($client['phone'] ?? $phone));
            $authMode = (string) ($client['auth_mode'] ?? $authMode);
        } else {
            $name = sanitize_text_field($client);
        }

        $message = sprintf(
            "✅ *CLIENTE CORRETTAMENTE REGISTRATO*\n\n👤 *Cliente:* %s\n📞 *Cellulare:* %s\n🔐 *Accesso scelto:* %s",
            $name !== '' ? $name : 'Cliente',
            sanitize_text_field($phone !== '' ? $phone : 'Non specificato'),
            $authMode === 'otp' ? 'OTP WhatsApp ad ogni accesso' : 'Password personale'
        );

        return self::sendToTeam($message, 'team_client_registered');
    }

    /**
     * @param array<string, mixed> $booking
     */
    public static function sendAppointmentReminder(array $booking): bool
    {
        $brand       = Pwa::getBrandConfig();
        $bookingCode = sanitize_text_field((string) ($booking['booking_code'] ?? ''));
        $message     = sprintf(
            "⏰ *PROMEMORIA APPUNTAMENTO — %s*\n\nCiao %s! Ti ricordiamo il tuo appuntamento di domani:\n\n" .
            "🔖 *Codice:* %s\n💇‍♀️ *Trattamento:* %s\n📅 *Quando:* %s alle ore %s\n✂️ *Operatrice:* %s\n\n" .
            "Vuoi modificare o annullare l'appuntamento? Clicca qui:\n👉 %s",
            strtoupper((string) ($brand['app_name'] ?? 'Duble Style')),
            sanitize_text_field((string) ($booking['client_name'] ?? 'Cliente')),
            $bookingCode,
            sanitize_text_field((string) ($booking['service_name'] ?? 'Trattamento')),
            self::formatDateItalian((string) ($booking['booking_date'] ?? '')),
            substr((string) ($booking['start_time'] ?? ''), 0, 5),
            sanitize_text_field((string) ($booking['staff_name'] ?? 'Staff')),
            add_query_arg('manage_booking', $bookingCode, home_url('/app/'))
        );

        return self::sendToClient((string) ($booking['client_phone'] ?? ''), $message, 'appointment_reminder');
    }

    /**
     * @param array<string, mixed> $booking
     */
    public static function notifyTeamRescheduleRequested(array $booking): bool
    {
        $note    = sanitize_text_field((string) ($booking['requested_note'] ?? ''));
        $message = sprintf(
            "🔄 *RICHIESTA MODIFICA APPUNTAMENTO (%s)*\n\n👤 *Cliente:* %s (%s)\n💇‍♀️ *Trattamento:* %s\n" .
            "📅 *Attuale:* %s alle %s\n🆕 *Richiesto:* %s alle %s\n%s\n👉 *Conferma o rifiuta dall'app:* %s",
            sanitize_text_field((string) ($booking['booking_code'] ?? '')),
            sanitize_text_field((string) ($booking['client_name'] ?? 'Cliente')),
            sanitize_text_field((string) ($booking['client_phone'] ?? 'Non specificato')),
            sanitize_text_field((string) ($booking['service_name'] ?? 'Trattamento')),
            self::formatDateItalian((string) ($booking['booking_date'] ?? '')),
            substr((string) ($booking['start_time'] ?? ''), 0, 5),
            self::formatDateItalian((string) ($booking['requested_date'] ?? '')),
            substr((string) ($booking['requested_time'] ?? ''), 0, 5),
            $note !== '' ? "📝 *Nota:* \"{$note}\"\n" : '',
            home_url('/app/home')
        );

        return self::sendToTeam($message, 'team_reschedule_request');
    }

    /**
     * @param array<string, mixed> $booking
     */
    public static function notifyClientRescheduleApproved(array $booking): bool
    {
        $brand   = Pwa::getBrandConfig();
        $message = sprintf(
            "✨ *MODIFICA CONFERMATA (%s)*\n\nCiao %s! La tua richiesta di modifica presso *%s* è stata confermata.\n\n" .
            "💇‍♀️ *Trattamento:* %s\n📅 *Nuovo appuntamento:* %s alle ore %s\n\nTi aspettiamo in salone!",
            sanitize_text_field((string) ($booking['booking_code'] ?? '')),
            sanitize_text_field((string) ($booking['client_name'] ?? 'Cliente')),
            (string) ($brand['app_name'] ?? 'Duble Style'),
            sanitize_text_field((string) ($booking['service_name'] ?? 'Trattamento')),
            self::formatDateItalian((string) ($booking['booking_date'] ?? '')),
            substr((string) ($booking['start_time'] ?? ''), 0, 5)
        );

        return self::sendToClient((string) ($booking['client_phone'] ?? ''), $message, 'client_reschedule_approved');
    }

    /**
     * @param array<string, mixed> $booking
     */
    public static function notifyClientRescheduleRejected(array $booking): bool
    {
        $bookingCode = sanitize_text_field((string) ($booking['booking_code'] ?? ''));
        $message     = sprintf(
            "⚠️ *AGGIORNAMENTO APPUNTAMENTO (%s)*\n\nCiao %s, non possiamo modificare perché non siamo disponibili nella fascia richiesta.\n\n" .
            "Vuoi annullare o rimane confermato come inizialmente prenotato (%s alle ore %s)?\n\n👉 Scegli direttamente da qui:\n%s",
            $bookingCode,
            sanitize_text_field((string) ($booking['client_name'] ?? 'Cliente')),
            self::formatDateItalian((string) ($booking['booking_date'] ?? '')),
            substr((string) ($booking['start_time'] ?? ''), 0, 5),
            add_query_arg('manage_booking', $bookingCode, home_url('/app/'))
        );

        return self::sendToClient((string) ($booking['client_phone'] ?? ''), $message, 'client_reschedule_rejected');
    }

    public static function sendOtpMessage(string $phone, string $firstName, string $otp): bool
    {
        $brand   = Pwa::getBrandConfig();
        $message = sprintf(
            "💇‍♀️ *%s*\n\nCiao %s! Il tuo codice di verifica per completare la registrazione è:\n\n🔑 *%s*\n\n" .
            "Inseriscilo nella WebApp per attivare il tuo profilo (valido 10 minuti).\n\nSe non hai richiesto tu questo codice, ignora questo messaggio.",
            (string) ($brand['app_name'] ?? 'Duble Style'),
            $firstName,
            $otp
        );

        return self::sendToClient($phone, $message, 'otp_verification');
    }

    public static function sendWelcomeMessage(string $phone, string $firstName): bool
    {
        $brand   = Pwa::getBrandConfig();
        $message = sprintf(
            "✨ *BENVENUTA IN %s!* ✨\n\nCiao %s! 💇‍♀️ Il tuo account è stato verificato con successo.\n\n" .
            "Da oggi puoi prenotare i tuoi appuntamenti, scegliere i tuoi trattamenti preferiti e gestire la tua area riservata direttamente da qui:\n👉 %s\n\nTi aspettiamo in salone!",
            strtoupper((string) ($brand['app_name'] ?? 'Duble Style')),
            $firstName,
            home_url('/entra')
        );

        return self::sendToClient($phone, $message, 'welcome_client');
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function sendMessage(array $config, string $toRecipient, string $body, string $context = 'general'): bool
    {
        $provider = (string) ($config['provider'] ?? 'evolution');

        return match ($provider) {
            'evolution' => self::sendViaEvolutionApi($config, $toRecipient, $body, $context),
            'greenapi'  => self::sendViaGreenApi($config, $toRecipient, $body, $context),
            'ultramsg'  => self::sendViaUltraMsg($config, $toRecipient, $body, $context),
            default     => false,
        };
    }

    /**
     * @return array{success: bool, message: string, state?: string}
     */
    public static function testConnection(bool $sendTestMessage = false): array
    {
        $config   = self::getConfig();
        $provider = $config['provider'];

        if ($provider === 'evolution') {
            $serverUrl    = rtrim((string) ($config['evolution_server_url'] ?? ''), '/');
            $instanceName = (string) ($config['evolution_instance_name'] ?? '');
            $apiKey       = (string) ($config['evolution_api_key'] ?? '');

            if ($serverUrl === '' || $instanceName === '' || $apiKey === '') {
                return ['success' => false, 'message' => 'Inserisci URL Server, Nome Istanza e API Key di Evolution API.'];
            }

            $response = wp_remote_get(sprintf('%s/instance/connectionState/%s', $serverUrl, rawurlencode($instanceName)), [
                'timeout' => 10,
                'headers' => ['apikey' => $apiKey],
            ]);

            if (is_wp_error($response)) {
                return ['success' => false, 'message' => 'Errore di connessione a Evolution API: ' . $response->get_error_message()];
            }

            $code = (int) wp_remote_retrieve_response_code($response);
            $body = json_decode(wp_remote_retrieve_body($response), true);
            if ($code < 200 || $code >= 300) {
                $rawMsg = $body['response']['message'] ?? $body['message'] ?? 'Verifica istanza e API Key.';
                $errMsg = is_array($rawMsg) ? implode(', ', array_map('strval', $rawMsg)) : (string) $rawMsg;
                return ['success' => false, 'message' => 'Evolution API ha restituito HTTP ' . $code . ': ' . $errMsg];
            }

            $state = (string) ($body['instance']['state'] ?? 'unknown');
            if ($state !== 'open') {
                return [
                    'success' => false,
                    'state'   => $state,
                    'message' => 'Evolution API risponde, ma la sessione WhatsApp non è attiva (Stato: ' . $state . '). Inquadra il QR Code.',
                ];
            }

            if ($sendTestMessage && $config['team_recipient'] !== '') {
                $recipient = self::formatRecipient($config['team_recipient'], 'evolution');
                if (!self::sendMessage($config, $recipient, "🔔 *TEST NOTIFICHE SALONE*\nConnessione a Evolution API stabilita con successo!", 'test')) {
                    return ['success' => false, 'state' => $state, 'message' => 'Istanza attiva ma invio messaggio di prova al gruppo fallito.'];
                }
                return ['success' => true, 'state' => $state, 'message' => 'Connessione stabilita con successo (Stato: open) e messaggio di test inviato al gruppo!'];
            }

            return ['success' => true, 'state' => $state, 'message' => 'Connessione stabilita con successo! Istanza attiva e connessa (Stato: open).'];
        }

        if ($sendTestMessage && $config['team_recipient'] !== '') {
            $sent = self::sendMessage($config, self::formatRecipient($config['team_recipient'], $provider), "🔔 *TEST NOTIFICHE SALONE*\nConnessione attiva!", 'test');
            return [
                'success' => $sent,
                'message' => $sent ? 'Messaggio di prova inviato con successo!' : 'Invio del messaggio di prova fallito. Controlla le credenziali.',
            ];
        }

        return ['success' => true, 'message' => 'Credenziali salvate.'];
    }

    public static function formatRecipient(string $recipient, string $provider = 'evolution'): string
    {
        $trimmed = trim($recipient);
        if ($trimmed === '' || str_ends_with($trimmed, '@g.us') || str_contains($trimmed, '@')) {
            return $trimmed;
        }
        return self::normalizePhone($trimmed, $provider);
    }

    public static function normalizePhone(string $raw, string $provider = 'evolution'): string
    {
        return RestController::toWhatsAppDigits($raw);
    }

    /**
     * @return array<string, mixed>
     */
    public static function getConfig(): array
    {
        $opts = get_option('cba_shop_settings', []);
        if (!is_array($opts)) {
            $opts = [];
        }

        $provider = sanitize_key((string) ($opts['whatsapp_provider'] ?? 'evolution'));
        if (!in_array($provider, ['evolution', 'greenapi', 'ultramsg'], true)) {
            $provider = 'evolution';
        }

        $teamRecipient = (string) ($opts['whatsapp_team_recipient'] ?? ($opts['ultramsg_team_recipient'] ?? ''));
        if (defined('CBA_WHATSAPP_TEAM_RECIPIENT')) {
            $teamRecipient = (string) CBA_WHATSAPP_TEAM_RECIPIENT;
        } elseif (defined('CBA_ULTRAMSG_TEAM_RECIPIENT')) {
            $teamRecipient = (string) CBA_ULTRAMSG_TEAM_RECIPIENT;
        }

        $constMap = [
            'evolution_server_url'    => 'CBA_EVOLUTION_SERVER_URL',
            'evolution_instance_name' => 'CBA_EVOLUTION_INSTANCE_NAME',
            'evolution_api_key'       => 'CBA_EVOLUTION_API_KEY',
            'greenapi_instance_id'    => 'CBA_GREENAPI_INSTANCE_ID',
            'greenapi_api_token'      => 'CBA_GREENAPI_API_TOKEN',
            'ultramsg_instance_id'    => 'CBA_ULTRAMSG_INSTANCE_ID',
            'ultramsg_token'          => 'CBA_ULTRAMSG_TOKEN',
        ];

        $config = [
            'enabled'        => !empty($opts['whatsapp_enabled']) || !empty($opts['ultramsg_enabled']),
            'provider'       => $provider,
            'team_recipient' => $teamRecipient,
        ];
        foreach ($constMap as $key => $constName) {
            $config[$key] = defined($constName) ? (string) constant($constName) : (string) ($opts[$key] ?? '');
        }

        return $config;
    }

    private static function sendToClient(string $rawPhone, string $message, string $context): bool
    {
        $config = self::getConfig();
        if (!$config['enabled']) {
            return false;
        }
        $clientPhone = self::normalizePhone($rawPhone, $config['provider']);
        return $clientPhone !== '' && self::sendMessage($config, $clientPhone, $message, $context);
    }

    private static function sendToTeam(string $message, string $context): bool
    {
        $config = self::getConfig();
        if (!$config['enabled'] || $config['team_recipient'] === '') {
            return false;
        }
        return self::sendMessage($config, self::formatRecipient($config['team_recipient'], $config['provider']), $message, $context);
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function sendViaEvolutionApi(array $config, string $toRecipient, string $body, string $context): bool
    {
        $serverUrl    = rtrim((string) ($config['evolution_server_url'] ?? ''), '/');
        $instanceName = (string) ($config['evolution_instance_name'] ?? '');
        $apiKey       = (string) ($config['evolution_api_key'] ?? '');

        if ($serverUrl === '' || $instanceName === '' || $apiKey === '') {
            error_log('[CBA WhatsApp][Evolution] Credenziali incomplete.');
            return false;
        }

        return self::postHttp(
            sprintf('%s/message/sendText/%s', $serverUrl, rawurlencode($instanceName)),
            wp_json_encode(['number' => $toRecipient, 'text' => $body]),
            ['Content-Type' => 'application/json; charset=utf-8', 'apikey' => $apiKey],
            "Evolution][{$context}"
        );
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function sendViaGreenApi(array $config, string $toRecipient, string $body, string $context): bool
    {
        $idInstance = (string) ($config['greenapi_instance_id'] ?? '');
        $apiToken   = (string) ($config['greenapi_api_token'] ?? '');
        if ($idInstance === '' || $apiToken === '') {
            error_log('[CBA WhatsApp][GreenAPI] Credenziali incomplete.');
            return false;
        }

        $chatId = str_contains($toRecipient, '@') ? $toRecipient : ($toRecipient . '@c.us');
        return self::postHttp(
            sprintf('https://api.green-api.com/waInstance%s/sendMessage/%s', rawurlencode($idInstance), rawurlencode($apiToken)),
            wp_json_encode(['chatId' => $chatId, 'message' => $body]),
            ['Content-Type' => 'application/json; charset=utf-8'],
            "GreenAPI][{$context}"
        );
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function sendViaUltraMsg(array $config, string $toRecipient, string $body, string $context): bool
    {
        $instanceId = (string) ($config['ultramsg_instance_id'] ?? '');
        $token      = (string) ($config['ultramsg_token'] ?? '');
        if ($instanceId === '' || $token === '') {
            error_log('[CBA WhatsApp][UltraMsg] Credenziali incomplete.');
            return false;
        }

        return self::postHttp(
            sprintf('https://api.ultramsg.com/%s/messages/chat', rawurlencode($instanceId)),
            ['token' => $token, 'to' => $toRecipient, 'body' => $body],
            [],
            "UltraMsg][{$context}"
        );
    }

    /**
     * @param string|array<string, string> $body
     * @param array<string, string> $headers
     */
    private static function postHttp(string $endpoint, string|array $body, array $headers, string $logTag): bool
    {
        $response = wp_remote_post($endpoint, [
            'method'      => 'POST',
            'timeout'     => 15,
            'redirection' => 2,
            'blocking'    => true,
            'headers'     => $headers,
            'body'        => $body,
        ]);

        if (is_wp_error($response)) {
            error_log("[CBA WhatsApp][{$logTag}] Errore: " . $response->get_error_message());
            return false;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            error_log("[CBA WhatsApp][{$logTag}] HTTP {$code} — " . trim((string) wp_remote_retrieve_body($response)));
            return false;
        }

        return true;
    }

    private static function formatDateItalian(string $isoDate): string
    {
        if ($isoDate === '' || ($timestamp = strtotime($isoDate)) === false) {
            return $isoDate;
        }

        $days = [
            'Sunday' => 'Domenica', 'Monday' => 'Lunedì', 'Tuesday' => 'Martedì',
            'Wednesday' => 'Mercoledì', 'Thursday' => 'Giovedì', 'Friday' => 'Venerdì', 'Saturday' => 'Sabato',
        ];
        $months = [
            '01' => 'Gennaio', '02' => 'Febbraio', '03' => 'Marzo', '04' => 'Aprile',
            '05' => 'Maggio', '06' => 'Giugno', '07' => 'Luglio', '08' => 'Agosto',
            '09' => 'Settembre', '10' => 'Ottobre', '11' => 'Novembre', '12' => 'Dicembre',
        ];

        return sprintf('%s %s %s %s', $days[date('l', $timestamp)] ?? '', date('j', $timestamp), $months[date('m', $timestamp)] ?? date('m', $timestamp), date('Y', $timestamp));
    }
}
