<?php

namespace App\Console\Commands;

use App\Mail\JourneyMail;
use App\Models\EmailSuppression;
use App\Models\User;
use App\Services\Journey\JourneyMailer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * Go-live check for the journey emails: shows whether the host could send them, who would get the first run, and (with --send-to)
 * sends one real sample through the configured mailer. Sends nothing to anyone else and records nothing.
 */
class JourneyMailCheck extends Command
{
    protected $signature = 'journey:mail-check {--send-to= : Send one sample email to this address through the real mailer}';

    protected $description = 'Check the host is ready to send journey emails, and optionally send one sample to yourself';

    public function handle(JourneyMailer $mailer): int
    {
        $default = (string) config('mail.default');
        $driver = (string) config("mail.mailers.$default.transport", $default);
        $host = (string) config("mail.mailers.$default.host", '');
        $from = (string) config('mail.from.address');
        $problems = $this->problems($driver, $host, $from);

        $due = $mailer->run(true);
        $bySequence = collect($due)->groupBy('sequence')->map->count();

        $this->table(['Check', 'Value'], [
            ['Journey emails switched on', config('journey_mail.enabled') ? 'yes' : 'no (JOURNEY_MAIL_ENABLED)'],
            ['Mailer', $default.' / '.$driver.($host !== '' ? ' / '.$host : '')],
            ['From', $from],
            ['Addresses suppressed', EmailSuppression::count()],
            ['People opted out', User::whereNotNull('journey_emails_off_at')->count()],
            ['Due on the first run', count($due).' (cap '.config('journey_mail.per_run').' per run)'],
            ['...by sequence', $bySequence->map(fn ($n, $s) => "$s: $n")->implode(', ') ?: 'none'],
        ]);

        foreach ($problems as $p) {
            $this->warn($p);
        }

        if (($to = trim((string) $this->option('send-to'))) && ! $this->sendSample($to)) {
            return self::FAILURE;
        }

        return $problems === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * What would stop journey emails reaching anyone: a mailer that keeps mail on the server, a development SMTP host,
     * or a sending address that is a placeholder.
     *
     * @return list<string>
     */
    private function problems(string $driver, string $host, string $from): array
    {
        $problems = [];

        if (in_array($driver, ['log', 'array'], true)) {
            $problems[] = "Mailer is '$driver': nothing would leave the server.";
        }
        if ($driver === 'smtp' && in_array($host, ['', 'mailpit', 'localhost', '127.0.0.1'], true)) {
            $problems[] = "SMTP host is '$host': set MAIL_HOST to the real mail server.";
        }
        if ($this->placeholder($from)) {
            $problems[] = "From address '$from' does not look like a real sending address.";
        }

        return $problems;
    }

    /** No address, or a domain set aside for examples and tests (RFC 2606, RFC 6761): mail from it reaches no one. */
    private function placeholder(string $from): bool
    {
        $domain = strtolower((string) substr((string) strrchr($from, '@'), 1));
        if ($domain === '') {
            return true;
        }

        $labels = explode('.', $domain);
        $tld = end($labels);
        $base = implode('.', array_slice($labels, -2));

        return in_array($tld, ['test', 'example', 'invalid', 'localhost'], true) || in_array($base, ['example.com', 'example.org', 'example.net'], true);
    }

    /** Sends one sample journey email to the address through the real mailer. False when it could not be sent. */
    private function sendSample(string $to): bool
    {
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->error('That is not a valid email address.');

            return false;
        }
        $user = User::where('email', $to)->first() ?? new User(['name' => 'there', 'email' => $to]);
        $step = config('journey_mail.sequences.profile.steps.profile_24h');
        $copy = ['subject' => '[Test] '.$step['subject'], 'heading' => $step['heading'], 'lines' => $step['lines'], 'action' => $step['action']];
        $unsub = $user->exists ? URL::signedRoute('journey.unsubscribe', ['user' => $user->id]) : null;

        try {
            Mail::to($to)->send(new JourneyMail($user, $copy, route('dashboard'), $unsub));
        } catch (\Throwable $e) {
            $this->error('Sample failed: '.$e::class.' '.mb_substr($e->getMessage(), 0, 200));

            return false;
        }
        $this->info("Sample handed to the mailer for $to. Check the inbox and spam folder, and that the unsubscribe link works.");

        return true;
    }
}
