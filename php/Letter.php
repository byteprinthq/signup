<?php

declare(strict_types=1);

namespace Signup;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

/**
 * A letter in the panel's own look and in the language of the person. The panel's template has a few English words of its own;
 * they are put into the language too. If an owner changed the template and they are not there any more, nothing happens.
 */
final class Letter extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    /** @param array<string, string|int> $names */
    public function __construct(public string $kind, public string $language, public array $names, public ?string $url = null)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        $names = $this->names + ['app' => (string) config('app.name')];
        $say = fn (string $key): string => Words::say($key, $names, $this->language, 'mail');
        $lines = [$say("{$this->kind}.text")];
        if (($names['reason'] ?? '') !== '') {
            $lines[] = $say('no.why');
        }
        $button = $this->url === null ? null : $say("{$this->kind}.button");
        $after = in_array($this->kind, ['confirm', 'known'], true) ? [$say("{$this->kind}.after")] : [];

        $html = view('notifications::email', [
            'level' => 'info', 'greeting' => $say('hello'), 'introLines' => $lines, 'outroLines' => $after,
            'actionText' => $button, 'actionUrl' => $this->url,
        ])->render();
        $html = str_replace(['Regards,', 'All rights reserved.'], [e($say('bye')), e($say('rights'))], $html);
        if ($button !== null) {
            $html = (string) preg_replace_callback('/If you[’\']re having trouble clicking the ".*?" button,\s+copy and paste the URL below into your web browser:/us', fn (): string => e($say('link')), $html);
        }
        // Our link is one long word. Unbroken it makes the letter wider than a phone.
        $html = str_replace('<a style="color: #3869D4;"', '<a style="color: #3869D4; word-break: break-all;"', $html);
        if ($this->language === 'ar') {
            $html = str_replace(['<html>', 'text-align: left'], ['<html dir="rtl" lang="ar">', 'text-align: right'], $html);
        }
        $text = implode("\n\n", array_filter([$say('hello'), ...$lines, $button === null ? null : "$button:\n{$this->url}", ...$after, $say('bye')."\n".$names['app']]));

        return (new MailMessage)->subject($say("{$this->kind}.subject"))->view(['html' => new HtmlString($html), 'raw' => $text]);
    }
}
