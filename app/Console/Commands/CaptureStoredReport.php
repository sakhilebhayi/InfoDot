<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\BusinessLocation;
use App\Models\BusinessVerification;
use App\Models\SeminarSellerProfile;
use App\Models\TeamProfile;
use App\Models\VerifiedIdentity;
use App\Support\Capture\Capture;
use App\Support\Capture\Country;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * Data capture brief, Phase 5: a read-only report of values stored before the shared reader existed. Each stored value is read with
 * the same reader the forms now use and counted as already standard, one the reader would tidy (a safe correction, such as a
 * username becoming a profile link or `ZA` becoming `South Africa`), or one it cannot read (only the person can say what was meant).
 *
 * Writes nothing, anywhere. Prints counts, and with `--ids` the ids of the records concerned. It never prints a stored value, so the
 * output can be shared without exposing anyone's details.
 */
class CaptureStoredReport extends Command
{
    protected $signature = 'capture:stored-report {--ids : List the record ids to tidy or ask about} {--json : Machine-readable output}';

    protected $description = 'Read-only report of stored values that do not yet match the data capture standard (nothing is changed)';

    /** Fields whose stored value feeds an identity match; a correction there needs its own decision (it changes what matches what). */
    private const IDENTITY_FIELDS = ['verified_identities.registration_country'];

    public function handle(): int
    {
        $rows = [];

        foreach ($this->fields() as $name => [$model, $column, $kind]) {
            $rows[] = $this->check($name, $model, $column, $kind);
        }

        if ($this->option('json')) {
            $this->line((string) json_encode($this->option('ids') ? $rows : array_map(fn ($r) => array_diff_key($r, ['tidy_ids' => 1, 'ask_ids' => 1]), $rows), JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->table(['Field', 'Checked', 'Standard', 'Would tidy', 'Ask the person', 'Empty'], array_map(fn ($r) => [
            $r['field'].($r['identity'] ? ' (identity match: decide separately)' : ''), $r['checked'], $r['standard'], $r['tidy'], $r['ask'], $r['empty'],
        ], $rows));

        if ($this->option('ids')) {
            foreach ($rows as $r) {
                if ($r['tidy_ids'] !== [] || $r['ask_ids'] !== []) {
                    $this->line($r['field'].': tidy ['.implode(', ', $r['tidy_ids']).'] ask ['.implode(', ', $r['ask_ids']).']');
                }
            }
        }

        $this->info('Nothing was changed.');

        return self::SUCCESS;
    }

    /**
     * Reads every stored value of one field and counts it as empty, already standard, one the standard would tidy, or one
     * to ask the person about.
     *
     * @param  class-string<Model>  $model
     * @return array<string, mixed>
     */
    private function check(string $name, string $model, string $column, string|\Closure $kind): array
    {
        $row = ['field' => $name, 'checked' => 0, 'standard' => 0, 'tidy' => 0, 'ask' => 0, 'empty' => 0, 'tidy_ids' => [], 'ask_ids' => []];

        $model::query()->orderBy('id')->each(function (Model $record) use (&$row, $column, $kind) {
            $stored = data_get($record, $column);
            $row['checked']++;

            if (! is_string($stored) || trim($stored) === '') {
                $row['empty']++;

                return;
            }

            $read = Capture::resolve($kind instanceof \Closure ? $kind($record) : $kind, $stored);

            if (! $read->ok()) {
                $row['ask']++;
                $row['ask_ids'][] = $record->getKey();
            } elseif ($read->value !== $stored) {
                $row['tidy']++;
                $row['tidy_ids'][] = $record->getKey();
            } else {
                $row['standard']++;
            }
        });

        $row['identity'] = in_array($name, self::IDENTITY_FIELDS, true);

        return $row;
    }

    /**
     * Each stored field and the kind the forms read it as. A kind may depend on the record (a phone is read in its business's country).
     *
     * @return array<string, array{0: class-string<Model>, 1: string, 2: string|\Closure}>
     */
    private function fields(): array
    {
        $fields = [
            'team_profiles.website' => [TeamProfile::class, 'website', 'web'],
            'team_profiles.contact_phone' => [TeamProfile::class, 'contact_phone', fn (TeamProfile $p) => 'phone:'.$p->phoneCountry()],
            'team_profiles.registration_country' => [TeamProfile::class, 'registration_country', 'country'],
            'team_profiles.billing_country' => [TeamProfile::class, 'billing_country', 'country'],
            'team_profiles.registration_number' => [TeamProfile::class, 'registration_number', 'registration'],
            'team_profiles.vat_number' => [TeamProfile::class, 'vat_number', fn (TeamProfile $p) => ($c = Country::code($p->registration_country)) === null ? 'vat' : "vat:$c"],
        ];

        foreach (TeamProfile::LINK_KEYS as $platform) {
            $fields["team_profiles.links.$platform"] = [TeamProfile::class, "links.$platform", "social:$platform"];
        }

        return $fields + [
            'business_verifications.website' => [BusinessVerification::class, 'website', 'web'],
            'business_verifications.registration_country' => [BusinessVerification::class, 'registration_country', 'country'],
            'business_verifications.phone' => [BusinessVerification::class, 'phone', fn (BusinessVerification $v) => 'phone:'.(Country::code($v->registration_country) ?? Country::HOME)],
            'business_locations.country' => [BusinessLocation::class, 'country', 'country'],
            'business_locations.province' => [BusinessLocation::class, 'province', fn (BusinessLocation $l) => ($c = Country::code($l->country)) === null ? 'province' : "province:$c"],
            'business_locations.postal_code' => [BusinessLocation::class, 'postal_code', fn (BusinessLocation $l) => ($c = Country::code($l->country)) === null ? 'postcode' : "postcode:$c"],
            'bookings.customer_phone' => [Booking::class, 'customer_phone', 'phone:'.Country::HOME],
            'seminar_seller_profiles.vat_number' => [SeminarSellerProfile::class, 'vat_number', 'vat:ZA'],
            'verified_identities.registration_country' => [VerifiedIdentity::class, 'registration_country', 'country'],
        ];
    }
}
