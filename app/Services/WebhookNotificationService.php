<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use stdClass;
use Throwable;

/**
 * Mengirim notifikasi eksternal melalui HTTP webhook/API untuk Email, WhatsApp, dan Telegram.
 */
class WebhookNotificationService
{
    /**
     * Kirim notifikasi ke Email melalui webhook/API.
     *
     * @param  array<string, mixed>  $data
     */
    public function sendEmail(
        string $event,
        string $title,
        string $message,
        array $recipient,
        array $data = [],
        string $priority = 'normal',
        ?string $timestamp = null,
    ): bool {
        $url = (string) env('WEBHOOK_EMAIL_URL', '');
        $token = (string) env('WEBHOOK_EMAIL_TOKEN', '');

        return $this->postWebhook(
            'email',
            $url,
            $this->buildPayload($event, $title, $message, $recipient, $data, $priority, $timestamp)
        );
    }

    /**
     * Kirim notifikasi ke WhatsApp melalui webhook/API.
     *
     * @param  array<string, mixed>  $data
     */
    public function sendWhatsApp(
        string $event,
        string $title,
        string $message,
        array $recipient,
        array $data = [],
        string $priority = 'normal',
        ?string $timestamp = null,
    ): bool {
        $url = (string) env('WEBHOOK_WA_URL', '');

        return $this->postWebhook(
            'whatsapp',
            $url,
            $this->buildPayload($event, $title, $message, $recipient, $data, $priority, $timestamp)
        );
    }

    /**
     * Kirim notifikasi ke Telegram melalui webhook/API.
     *
     * @param  array<string, mixed>  $data
     */
    public function sendTelegram(
        string $event,
        string $title,
        string $message,
        array $recipient,
        array $data = [],
        string $priority = 'normal',
        ?string $timestamp = null,
    ): bool {
        $url = (string) env('WEBHOOK_TELEGRAM_URL', '');
        $token = (string) env('WEBHOOK_TELEGRAM_TOKEN', '');

        return $this->postWebhook(
            'telegram',
            $url,
            $this->buildPayload($event, $title, $message, $recipient, $data, $priority, $timestamp)
        );
    }

    /**
     * Susun payload standar webhook notifikasi.
     *
     * @param  array<string, mixed>  $recipient
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function buildPayload(
        string $event,
        string $title,
        string $message,
        array $recipient,
        array $data = [],
        string $priority = 'normal',
        ?string $timestamp = null,
    ): array {
        return [
            'event' => $event,
            'notification' => [
                'title' => $title,
                'message' => $message,
                'priority' => $priority,
            ],
            'recipient' => $recipient === [] ? new stdClass() : $recipient,
            'data' => $data === [] ? new stdClass() : $data,
            'timestamp' => $timestamp ?: Carbon::now()->toIso8601String(),
        ];
    }

    /**
     * Helper bersama untuk hit API webhook dengan timeout & logging error.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function postWebhook(string $channel, string $url, array $payload): bool
    {
        $url = trim($url);
        if ($url === '') {
            Log::warning("WebhookNotificationService: URL untuk channel {$channel} belum dikonfigurasi.");

            return false;
        }

        try {
            $request = Http::acceptJson()->timeout(10);

            $rawBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $response = $request
                ->withBody($rawBody !== false ? $rawBody : '{}', 'application/json')
                ->post($url);

            if (!$response->successful()) {
                Log::error("WebhookNotificationService: Gagal kirim {$channel}.", [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return false;
            }

            return true;
        } catch (Throwable $e) {
            Log::error("WebhookNotificationService: Exception saat kirim {$channel}.", [
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
