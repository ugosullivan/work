<?php

namespace App\Notifications\Channels;

use Illuminate\Http\Client\Response;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends notifications to the self-hosted ntfy server.
 *
 * In a notification:  via() returns [NtfyChannel::class], toNtfy() returns an NtfyMessage.
 * Topic order:        the message's topic(), then routeNotificationForNtfy() on the
 *                     notifiable (or Notification::route('ntfy', 'topic')), then NTFY_TOPIC.
 *
 * If NTFY_URL or NTFY_TOKEN is missing, nothing is sent (handy locally). A failed
 * send is logged rather than thrown, so an alert never breaks the request or job
 * that triggered it.
 */
class NtfyChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        $url = rtrim((string) config('services.ntfy.url'), '/');
        $token = (string) config('services.ntfy.token');

        if ($url === '' || $token === '') {
            return;
        }

        /** @var NtfyMessage $message */
        $message = $notification->toNtfy($notifiable);

        $topic = $message->topic
            ?? (method_exists($notifiable, 'routeNotificationFor') ? $notifiable->routeNotificationFor('ntfy', $notification) : null)
            ?? config('services.ntfy.topic');

        try {
            $this->publish($message, $topic)->throw();
        } catch (\Throwable $e) {
            Log::warning('ntfy: failed to send notification', [
                'topic' => $topic,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Publish one message and return ntfy's response without throwing on an
     * HTTP error, so callers such as ntfy:test can report what happened.
     */
    public function publish(NtfyMessage $message, ?string $topic = null): Response
    {
        $payload = array_filter([
            'topic' => $message->topic ?? $topic ?? config('services.ntfy.topic'),
            'message' => $message->body,
            'title' => $message->title,
            'priority' => $message->priority,
            'tags' => $message->tags ?: null,
            'click' => $message->click,
            'actions' => $message->actions ?: null,
        ], fn ($value) => $value !== null);

        // Publishing JSON to the server root lets titles and bodies hold any
        // characters, unlike ntfy's header-based API.
        return Http::withToken((string) config('services.ntfy.token'))
            ->timeout(10)
            ->post(rtrim((string) config('services.ntfy.url'), '/'), $payload);
    }
}
