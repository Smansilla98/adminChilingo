<?php

namespace App\Services;

use App\Models\WhatsappMensaje;
use App\Services\WhatsApp\CloudApiClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Twilio\Exceptions\TwilioException;
use Twilio\Rest\Client;

class WhatsAppService
{
    protected ?Client $client = null;

    protected string $from;

    protected ?CloudApiClient $cloud = null;

    public function __construct()
    {
        $this->from = trim((string) config('services.twilio.whatsapp_from', ''));

        if ($this->driver() === 'cloud') {
            $this->cloud = new CloudApiClient(
                config('services.whatsapp.cloud.token'),
                config('services.whatsapp.cloud.phone_number_id'),
                (string) config('services.whatsapp.cloud.api_version', 'v21.0'),
            );

            return;
        }

        $sid = config('services.twilio.account_sid');
        $token = config('services.twilio.auth_token');

        if ($sid && $token) {
            $this->client = new Client($sid, $token);
        }
    }

    /** Interruptor general: sin esto no sale ningún WhatsApp (avisos, difusión, recordatorios, recuperación). */
    public static function habilitado(): bool
    {
        return (bool) config('services.whatsapp.avisos_habilitados');
    }

    /** Respuesta para los envíos cuando el canal está apagado. */
    private static function apagado(): array
    {
        return ['success' => false, 'error' => 'WhatsApp está apagado (WHATSAPP_AVISOS_HABILITADOS=false). El aviso sale por la app.'];
    }

    /** Driver activo: 'twilio' (por defecto) o 'cloud' (WhatsApp Business Cloud API de Meta). */
    public function driver(): string
    {
        return config('services.whatsapp.driver') === 'cloud' ? 'cloud' : 'twilio';
    }

    /**
     * Inyecta un cliente Twilio (tests). No usar en producción.
     */
    public function setClient(Client $client): void
    {
        $this->client = $client;
    }

    /**
     * Indica si el servicio está configurado.
     */
    public function isConfigured(): bool
    {
        if ($this->driver() === 'cloud') {
            return $this->cloud?->configurado() ?? false;
        }

        return $this->client !== null && $this->from !== '';
    }

    /**
     * URL pública que Twilio llamará con el estado del mensaje.
     * Vacío si no hay URL alcanzable (localhost no sirve).
     */
    public function statusCallbackUrl(): ?string
    {
        $configured = trim((string) config('services.twilio.status_callback_url', ''));
        if ($configured !== '') {
            return $configured;
        }

        $appUrl = rtrim((string) config('app.url'), '/');
        if ($appUrl === '' || str_contains($appUrl, 'localhost') || str_contains($appUrl, '127.0.0.1')) {
            return null;
        }

        return $appUrl.'/webhooks/twilio/whatsapp-status';
    }

    /**
     * Envía una plantilla aprobada por WhatsApp Cloud API. Devuelve la misma forma que send().
     *
     * @param  list<string>  $parametros
     * @return array<string, mixed>
     */
    public function sendTemplate(string $to, string $plantilla, string $idioma, array $parametros = [], array $context = []): array
    {
        if (! self::habilitado()) {
            return self::apagado();
        }

        if ($this->driver() !== 'cloud' || $this->cloud === null) {
            return ['success' => false, 'error' => 'El driver activo no es WhatsApp Cloud API (WHATSAPP_DRIVER=cloud).'];
        }

        $toNormalized = self::normalizePhone($to);
        if ($toNormalized === '' || ! preg_match('/^\+[1-9]\d{7,14}$/', $toNormalized)) {
            return ['success' => false, 'error' => 'Número de destino inválido.', 'reintentable' => false];
        }

        $resultado = $this->cloud->enviarPlantilla($toNormalized, $plantilla, $idioma, $parametros);
        if (! $resultado['success']) {
            return ['success' => false, 'error' => $resultado['error'], 'codigo' => $resultado['codigo'], 'reintentable' => $resultado['reintentable']];
        }

        $sid = (string) $resultado['wamid'];
        $row = $this->persistAccepted($sid, $toNormalized, WhatsappMensaje::STATUS_QUEUED, $context);

        return [
            'success' => true,
            'sid' => $sid,
            'status' => $row->status ?? WhatsappMensaje::STATUS_QUEUED,
            'accepted_by_provider' => true,
            'mensaje_id' => $row?->id,
        ];
    }

    /**
     * Envía una plantilla de Twilio Content (ContentSid) por WhatsApp. Es la forma que exige el remitente
     * cuando el texto libre se rechaza (error «ContentSid Required»). Devuelve la misma forma que send().
     *
     * Twilio espera contentVariables como objeto JSON con claves string ({"1": "..."}). PHP convierte
     * la clave '1' en el entero 1, así que el array llega con claves int; el cast a objeto del
     * json_encode las vuelve a emitir como "1", "2"… (ver WhatsAppContentTemplateTest).
     *
     * @param  array<int|string, string>  $variables  Variables de la plantilla: {{1}} => variables['1'].
     * @param  array{tipo?: string, alumno_id?: int|null, user_id?: int|null, cuota_id?: int|null}  $context
     * @return array<string, mixed>
     */
    public function sendContentTemplate(string $to, string $contentSid, array $variables = [], array $context = []): array
    {
        if (! self::habilitado()) {
            return self::apagado();
        }

        if ($this->driver() === 'cloud') {
            return ['success' => false, 'error' => 'Con WhatsApp Cloud usá sendTemplate().'];
        }

        if (! $this->isConfigured()) {
            return ['success' => false, 'error' => 'WhatsApp no configurado (TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN, TWILIO_WHATSAPP_FROM).'];
        }

        $toNormalized = self::normalizePhone($to);
        if ($toNormalized === '') {
            return ['success' => false, 'error' => 'Número de destino inválido.'];
        }

        $payload = [
            'from' => 'whatsapp:'.$this->from,
            'contentSid' => $contentSid,
            'contentVariables' => json_encode((object) $variables, JSON_UNESCAPED_UNICODE),
        ];
        $callback = $this->statusCallbackUrl();
        if ($callback) {
            $payload['statusCallback'] = $callback;
        }

        try {
            $message = $this->client->messages->create('whatsapp:'.$toNormalized, $payload);
        } catch (TwilioException $e) {
            Log::warning('WhatsApp: Twilio rechazó la plantilla', [
                'telefono' => $toNormalized,
                'content_sid' => $contentSid,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'error' => $e->getMessage()];
        }

        $sid = (string) $message->sid;
        $status = WhatsappMensaje::normalizeStatus($message->status ?? WhatsappMensaje::STATUS_QUEUED)
            ?? WhatsappMensaje::STATUS_QUEUED;

        $row = $this->persistAccepted($sid, $toNormalized, $status, $context);

        return [
            'success' => true,
            'sid' => $sid,
            'status' => $row->status ?? $status,
            'accepted_by_provider' => true,
            'delivered_to_recipient' => $row?->isDeliveredToRecipient() ?? false,
        ];
    }

    /**
     * Normaliza un número para WhatsApp (envíos y links wa.me): +código de país y número, sin separadores.
     * Los números argentinos salen siempre como +54 9 + área + número (sin 0 ni 15): es el formato que
     * WhatsApp exige para celulares de Argentina. Sin el 9 el mensaje no llega y el link abre un chat vacío.
     * Los números con + (o 00) de otro país se respetan.
     */
    public static function normalizePhone(string $phone): string
    {
        $phone = trim((string) preg_replace('/^whatsapp:/i', '', trim($phone)));
        $digitos = (string) preg_replace('/\D+/', '', $phone);
        if ($digitos === '') {
            return '';
        }
        $conPrefijo = str_starts_with($phone, '+') || str_starts_with($digitos, '00');
        if (str_starts_with($digitos, '00')) {
            $digitos = substr($digitos, 2);
        }
        if ($conPrefijo && ! str_starts_with($digitos, '54')) {
            return '+'.$digitos;
        }

        return '+'.self::argentinoParaWhatsApp($digitos);
    }

    /** Dígitos de un teléfono argentino en formato WhatsApp: 549 + área + número. */
    public static function argentinoParaWhatsApp(string $digitos): string
    {
        $n = $digitos;
        if (str_starts_with($n, '54') && strlen($n) >= 11) {
            $n = substr($n, 2);
        }
        if (str_starts_with($n, '09') && strlen($n) >= 11) {
            $n = substr($n, 1);
        }
        if (str_starts_with($n, '9') && strlen($n) >= 10) {
            $n = substr($n, 1);
        }
        if (str_starts_with($n, '0')) {
            $n = substr($n, 1);
        }
        if (preg_match('/^15(\d{8})$/', $n, $m)) {
            // 15 sin característica: celular de CABA/AMBA.
            $n = '11'.$m[1];
        } elseif (strlen($n) === 12 && preg_match('/^(\d{2,4}?)15(\d{6,8})$/', $n, $m)) {
            // Área + 15 + número (11 15 1234-5678, 223 15 456-7890): el 15 no va en el formato internacional.
            $n = $m[1].$m[2];
        } elseif (strlen($n) === 8) {
            // Sin característica: se asume CABA/AMBA.
            $n = '11'.$n;
        }

        return '549'.$n;
    }

    /** Link wa.me listo para abrir (con mensaje opcional); null si no hay teléfono. */
    public static function enlace(?string $telefono, ?string $mensaje = null): ?string
    {
        $numero = ltrim(self::normalizePhone((string) $telefono), '+');
        if (strlen($numero) < 10) {
            return null;
        }

        return 'https://wa.me/'.$numero.($mensaje !== null && $mensaje !== '' ? '?text='.rawurlencode($mensaje) : '');
    }

    /**
     * Envía un mensaje de texto por WhatsApp.
     *
     * success=true significa que Twilio aceptó la solicitud (hay SID), no que WhatsApp lo entregó.
     *
     * @param  array{tipo?: string, alumno_id?: int|null, user_id?: int|null, cuota_id?: int|null}  $context
     * @return array{success: bool, sid?: string, status?: string, accepted_by_provider?: bool, delivered_to_recipient?: bool, error?: string}
     */
    public function send(string $body, string $to, array $context = []): array
    {
        if (! self::habilitado()) {
            return self::apagado();
        }

        if ($this->driver() === 'cloud') {
            // La Cloud API sólo acepta plantillas aprobadas para mensajes iniciados por la organización.
            return ['success' => false, 'error' => 'Con WhatsApp Cloud el envío requiere una plantilla aprobada (sendTemplate).'];
        }

        if (! $this->isConfigured()) {
            return ['success' => false, 'error' => 'WhatsApp no configurado (TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN, TWILIO_WHATSAPP_FROM).'];
        }

        $toNormalized = self::normalizePhone($to);
        if ($toNormalized === '') {
            return ['success' => false, 'error' => 'Número de destino inválido.'];
        }

        $from = 'whatsapp:'.$this->from;
        $toWhatsApp = 'whatsapp:'.$toNormalized;

        $payload = [
            'from' => $from,
            'body' => $body,
        ];
        $callback = $this->statusCallbackUrl();
        if ($callback) {
            $payload['statusCallback'] = $callback;
        }

        try {
            $message = $this->client->messages->create($toWhatsApp, $payload);
        } catch (TwilioException $e) {
            Log::warning('WhatsApp: Twilio rechazó el envío', [
                'telefono' => $toNormalized,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'error' => $e->getMessage()];
        }

        $sid = (string) $message->sid;
        $status = WhatsappMensaje::normalizeStatus($message->status ?? WhatsappMensaje::STATUS_QUEUED)
            ?? WhatsappMensaje::STATUS_QUEUED;

        $row = $this->persistAccepted($sid, $toNormalized, $status, $context);

        Log::info('WhatsApp: Twilio aceptó el envío', [
            'sid' => $sid,
            'status' => $status,
            'mensaje_id' => $row?->id,
            'tipo' => $context['tipo'] ?? 'manual',
        ]);

        return [
            'success' => true,
            'sid' => $sid,
            'status' => $row->status ?? $status,
            'accepted_by_provider' => true,
            'delivered_to_recipient' => $row?->isDeliveredToRecipient() ?? false,
        ];
    }

    /**
     * @param  array{tipo?: string, alumno_id?: int|null, user_id?: int|null, cuota_id?: int|null}  $context
     */
    protected function persistAccepted(string $sid, string $telefono, string $status, array $context): ?WhatsappMensaje
    {
        if ($sid === '' || ! Schema::hasTable('whatsapp_mensajes')) {
            return null;
        }

        try {
            $existente = WhatsappMensaje::query()->where('twilio_sid', $sid)->first();
            if ($existente) {
                $this->mergeContext($existente, $context);

                return $existente;
            }

            return WhatsappMensaje::query()->create([
                'twilio_sid' => $sid,
                'telefono' => $telefono,
                'tipo' => $context['tipo'] ?? 'manual',
                'alumno_id' => $context['alumno_id'] ?? null,
                'user_id' => $context['user_id'] ?? null,
                'cuota_id' => $context['cuota_id'] ?? null,
                'status' => $status,
                'accepted_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('WhatsApp: no se pudo persistir el SID', [
                'sid' => $sid,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Si el callback llegó antes que el persist, completar alumno/cuota/tipo sin tocar el estado real.
     *
     * @param  array{tipo?: string, alumno_id?: int|null, user_id?: int|null, cuota_id?: int|null}  $context
     */
    protected function mergeContext(WhatsappMensaje $existente, array $context): void
    {
        foreach (['alumno_id', 'user_id', 'cuota_id'] as $field) {
            if (! $existente->{$field} && ! empty($context[$field])) {
                $existente->{$field} = $context[$field];
            }
        }
        $tipo = $context['tipo'] ?? null;
        if ($tipo && in_array($existente->tipo, ['manual', 'callback', ''], true)) {
            $existente->tipo = $tipo;
        }
        if ($existente->isDirty()) {
            $existente->save();
        }
    }
}
