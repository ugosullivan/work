<?php

namespace App\Notifications\Channels;

/**
 * A push notification for ntfy. Build one in a notification's toNtfy() method.
 *
 * Priority: 1 (min) to 5 (urgent); 3 is the default.
 * Tags: ntfy emoji short codes ("warning", "moneybag") or plain labels.
 */
class NtfyMessage
{
    public ?string $title = null;

    public int $priority = 3;

    /** @var list<string> */
    public array $tags = [];

    public ?string $click = null;

    public ?string $topic = null;

    /** @var list<array<string, mixed>> ntfy action buttons, at most 3. */
    public array $actions = [];

    public function __construct(public string $body = '') {}

    public static function create(string $body = ''): self
    {
        return new self($body);
    }

    public function body(string $body): self
    {
        $this->body = $body;

        return $this;
    }

    public function title(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function priority(int $priority): self
    {
        $this->priority = max(1, min(5, $priority));

        return $this;
    }

    /** @param  list<string>  $tags */
    public function tags(array $tags): self
    {
        $this->tags = $tags;

        return $this;
    }

    /** URL opened when the notification is tapped. */
    public function click(string $url): self
    {
        $this->click = $url;

        return $this;
    }

    /** A button that opens a URL on the phone. */
    public function viewAction(string $label, string $url): self
    {
        $this->actions[] = ['action' => 'view', 'label' => $label, 'url' => $url, 'clear' => true];

        return $this;
    }

    /** A button that makes the request from the phone without opening anything. */
    public function httpAction(string $label, string $url, string $method = 'POST'): self
    {
        $this->actions[] = ['action' => 'http', 'label' => $label, 'url' => $url, 'method' => $method, 'clear' => true];

        return $this;
    }

    /** Send to this topic instead of the notifiable's or the default one. */
    public function topic(string $topic): self
    {
        $this->topic = $topic;

        return $this;
    }
}
