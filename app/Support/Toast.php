<?php

namespace App\Support;

/**
 * Short-lived news for the pop-up area (R-64 phase 10). Called from a controller after the work is done and confirmed, so the pop-up appears on the page
 * that follows the redirect and never before the server has said yes. A message people need to come back to stays on the page; this is for "Saved".
 */
final class Toast
{
    public static function flash(string $text, string $tone = 'ok', string $label = 'Done'): void
    {
        session()->flash('toast', ['text' => $text, 'tone' => in_array($tone, ['ok', 'info', 'warn'], true) ? $tone : 'ok', 'label' => $label]);
    }

    /** Words for the status codes Fortify and Jetstream leave in the session. */
    private const CODES = [
        'profile-information-updated' => 'Your profile was saved.',
        'password-updated' => 'Your password was changed.',
        'verification-link-sent' => 'A new verification link was sent to your email address.',
        'two-factor-authentication-enabled' => 'Two factor authentication is on.',
        'two-factor-authentication-confirmed' => 'Two factor authentication is confirmed.',
        'two-factor-authentication-disabled' => 'Two factor authentication is off.',
        'recovery-codes-generated' => 'New recovery codes were made. Keep them somewhere safe.',
        'password-confirmed' => 'Password confirmed.',
    ];

    /**
     * What the last request left in the session, as a pop-up. Many pages also show the same note inline, but a long settings page can
     * have it below the fold, so the pop-up always appears: a save is never silent. A request that set a pop-up itself (flash) wins.
     *
     * @return array{text: string, tone: string, label: string}|null
     */
    public static function fromSession(?string $firstError = null): ?array
    {
        if (is_array($toast = session('toast')) && ! empty($toast['text'])) {
            return $toast;
        }

        $keys = ['status' => 'ok', 'error' => 'warn', 'flash.banner' => 'ok'];
        foreach (array_keys((array) session()->all()) as $key) {
            if (is_string($key) && preg_match('/(_notice|_ok|_error|_failed)$/', $key)) {
                $keys[$key] = str_ends_with($key, '_error') || str_ends_with($key, '_failed') ? 'warn' : 'ok';
            }
        }

        foreach ($keys as $key => $tone) {
            $value = session($key);
            if (! is_string($value) || trim($value) === '') {
                continue;
            }
            $text = self::CODES[$value] ?? $value;
            if (self::CODES[$value] ?? null) {
                $tone = 'ok';
            } elseif (! str_contains($text, ' ')) {
                continue; // an unknown code, not a sentence
            }

            return ['text' => $text, 'tone' => $tone, 'label' => $tone === 'warn' ? 'Check this' : 'Done'];
        }

        // A save that failed validation sends the person back to the form: say so even if the form shows its errors lower down.
        if ($firstError !== null && trim($firstError) !== '') {
            return ['text' => 'That did not go through. '.$firstError, 'tone' => 'warn', 'label' => 'Check this'];
        }

        return null;
    }
}
