<?php

namespace App\Console\Commands;

use App\Notifications\Channels\NtfyChannel;
use App\Notifications\Channels\NtfyMessage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class NtfyTest extends Command
{
    protected $signature = 'ntfy:test {message? : Text to send} {--topic= : Topic to send to (default NTFY_TOPIC)}';

    protected $description = 'Send a test push notification through the self-hosted ntfy server';

    public function handle(NtfyChannel $ntfy): int
    {
        $url = rtrim((string) config('services.ntfy.url'), '/');
        $token = (string) config('services.ntfy.token');
        $topic = $this->option('topic') ?: config('services.ntfy.topic');

        if ($url === '' || $token === '' || ! $topic) {
            $this->components->error('Set NTFY_URL, NTFY_TOKEN and NTFY_TOPIC in the environment first.');

            return self::FAILURE;
        }

        // Check the server and token first, so a bad token gets its own message.
        $account = Http::withToken($token)->timeout(10)->get("$url/v1/account");

        if (! $account->successful() || $account->json('username') === null) {
            $this->components->error("Cannot use $url with this token (HTTP {$account->status()}). Check NTFY_URL and NTFY_TOKEN.");

            return self::FAILURE;
        }

        $user = $account->json('username');
        $body = $this->argument('message') ?? 'Test from '.config('app.name').' at '.now()->format('H:i:s');

        $response = $ntfy->publish(
            NtfyMessage::create($body)->title(config('app.name'))->tags(['bell']),
            $topic,
        );

        if ($response->status() === 403) {
            $this->components->error("User \"$user\" may not write to topic \"$topic\". On the ntfy container: ntfy access $user '$topic' write-only");

            return self::FAILURE;
        }

        if (! $response->successful()) {
            $this->components->error("ntfy refused the message (HTTP {$response->status()}): ".$response->body());

            return self::FAILURE;
        }

        $this->components->info("Sent to topic \"$topic\" as $user.");

        return self::SUCCESS;
    }
}
