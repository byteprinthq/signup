<?php

declare(strict_types=1);

namespace Signup;

use Illuminate\Support\Facades\Log;
use Throwable;

/** Asks Cloudflare Turnstile or hCaptcha whether the check was passed. Only when the owner has entered keys. */
final class Captcha
{
    private const array ASK = ['turnstile' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify', 'hcaptcha' => 'https://api.hcaptcha.com/siteverify'];

    /** The address of the person is not sent along: both services work without it. */
    public static function passed(string $kind, string $site, string $answer): bool
    {
        if ($answer === '' || strlen($answer) > 8192 || ! isset(self::ASK[$kind])) {
            return false;
        }
        try {
            $said = Outside::to(self::ASK[$kind], 8)->asForm()->post(self::ASK[$kind], ['secret' => Options::captchaSecret(), 'response' => $answer] + ($kind === 'hcaptcha' ? ['sitekey' => $site] : []));

            return $said->successful() && $said->json('success') === true;
        } catch (Throwable $problem) {
            Log::warning('Sign-up could not ask the captcha service: '.$problem->getMessage());

            return false;
        }
    }
}
