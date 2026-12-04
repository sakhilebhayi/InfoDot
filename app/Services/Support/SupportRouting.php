<?php

namespace App\Services\Support;

use App\Support\BusinessTools;
use App\Support\Platforms;

/**
 * Where an enquiry goes. Decided from the department the person picked (checked against the list in config/support.php) and the mailbox the
 * host has set for it; a typed address is never used. No mailbox for a department: the general one. No general one: nobody is emailed and the
 * enquiry waits in the staff desk.
 */
final class SupportRouting
{
    /** @return array<string, array<string, mixed>> */
    public function departments(): array
    {
        return (array) config('support.departments', []);
    }

    public function isDepartment(string $key): bool
    {
        return array_key_exists($key, $this->departments());
    }

    /** The mailbox for a department, or null when neither it nor the general one is set. */
    public function recipient(string $department): ?string
    {
        $own = trim((string) config('support.departments.'.$department.'.to', ''));
        $general = trim((string) config('support.general_to', ''));

        foreach ([$own, $general] as $address) {
            if ($address !== '' && filter_var($address, FILTER_VALIDATE_EMAIL)) {
                return $address;
            }
        }

        return null;
    }

    /**
     * What the "platform concerned" list offers: the wider ecosystem, InfoDot, and every platform that is live and shown to people.
     *
     * @return array<string, string> key => name
     */
    public function platforms(): array
    {
        $list = ['ecosystem' => 'Not one platform, or the whole ecosystem', 'infodot' => 'InfoDot'];

        foreach (array_keys(Platforms::visible()) as $key) {
            if ($key === 'infodot' || ! BusinessTools::shown((string) $key)) {
                continue;
            }
            $list[(string) $key] = (string) (BusinessTools::catalogue()[$key]['name'] ?? config('ecosystem.platforms.'.$key.'.name'));
        }

        return $list;
    }
}
