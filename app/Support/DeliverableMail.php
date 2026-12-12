<?php

namespace App\Support;

/**
 * Whether mail sent now would really leave the building: a sender address is set (and is not a placeholder), and the default
 * mailer is not the log or array transport. For failover or round-robin mailers none of the transports behind them may be one
 * of those, because a fallback to the log would look like a delivery. Used by the commands that may only report "delivered"
 * when a real transport accepted the message.
 */
final class DeliverableMail
{
    public static function configured(): bool
    {
        if (blank(config('mail.from.address')) || str_ends_with((string) config('mail.from.address'), '@example.com')) {
            return false;
        }

        return self::mailerIsReal((string) config('mail.default'));
    }

    private static function mailerIsReal(string $mailer, int $depth = 0): bool
    {
        $config = config("mail.mailers.{$mailer}");
        if (! is_array($config) || $depth > 3) {
            return false;
        }
        $transport = (string) ($config['transport'] ?? '');
        if (in_array($transport, ['failover', 'roundrobin'], true)) {
            $inner = (array) ($config['mailers'] ?? []);

            return $inner !== [] && collect($inner)->every(fn ($m) => self::mailerIsReal((string) $m, $depth + 1));
        }

        return $transport !== '' && ! in_array($transport, ['log', 'array'], true);
    }
}
