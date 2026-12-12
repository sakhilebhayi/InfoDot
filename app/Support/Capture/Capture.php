<?php

namespace App\Support\Capture;

use App\Models\TeamProfile;
use App\Rules\CountryName;
use App\Rules\PhoneNumber;
use App\Rules\Readable;
use App\Rules\SocialProfileLink;
use App\Rules\WebAddressLink;
use Illuminate\Http\Request;

/**
 * One place where a form's typed values are read into their standard forms before validation, so every form
 * that takes a website or a social profile treats it the same way.
 */
final class Capture
{
    /**
     * Read the named fields of the request into their standard forms. A field that was read is replaced in the
     * request by its standard form; one that could not be read is left as typed, for the rule to refuse with a
     * message. Kinds are `web`, `social:<platform>`, `country`, `money`, and `phone`, `registration`, `vat`, `province`
     * or `postcode`, each optionally followed by `:<country code>`; a field name may use dots (`links.instagram`).
     *
     * @param  array<string, string>  $fields  field name => kind
     * @return array<string, Captured> field name => what became of it
     */
    public static function read(Request $request, array $fields): array
    {
        $input = $request->all();
        $captured = $changed = [];
        $earlier = self::typedEarlier($request);
        $tidied = [];
        foreach ($fields as $field => $kind) {
            $typed = data_get($input, $field);
            // Only text is read; anything else is left for the field's rule to refuse.
            if (! is_string($typed)) {
                continue;
            }
            $result = self::resolve($kind, $typed);
            if ($result->changed()) {
                $tidied[$field] = ['typed' => $result->typed, 'value' => (string) $result->value];
            }
            // The form came back after a refusal elsewhere and still holds the form we tidied this field into: what was
            // first typed is what the person entered, so the trace keeps that rather than recording nothing.
            if ($result->ok() && isset($earlier[$field]) && $earlier[$field]['value'] === $typed && $result->value === $typed) {
                $result = new Captured($earlier[$field]['typed'], $result->value, null, $result->shown);
            }
            $captured[$field] = $result;
            if ($result->ok()) {
                data_set($input, $field, $result->value);
                $top = explode('.', $field)[0];
                $changed[$top] = $input[$top];
            }
        }
        $request->merge($changed);
        if ($request->hasSession()) {
            $request->session()->put(self::typedKey($request), $tidied);
        }

        return $captured;
    }

    /**
     * What this page's last save typed into each field the reader tidied, so a save that was refused for another field does
     * not lose it. Read once: each save replaces it.
     *
     * @return array<string, array{typed: string, value: string}>
     */
    private static function typedEarlier(Request $request): array
    {
        if (! $request->hasSession()) {
            return [];
        }
        $earlier = $request->session()->pull(self::typedKey($request), []);

        return is_array($earlier) ? $earlier : [];
    }

    private static function typedKey(Request $request): string
    {
        return 'capture.typed.'.sha1($request->method().' '.$request->path());
    }

    /** Read one typed value of the given kind. */
    public static function resolve(string $kind, mixed $typed): Captured
    {
        [$type, $about] = explode(':', $kind, 2) + [1 => null];

        return match ($type) {
            'social' => SocialProfile::resolve((string) $about, $typed, Country::HOME),
            'phone' => Phone::resolve($typed, $about),
            'country' => Country::resolve($typed),
            'registration' => Identifier::registration($typed, $about),
            'vat' => Identifier::vat($typed, $about),
            'money' => Money::resolve($typed),
            'province' => Place::province($typed, $about),
            'postcode' => Place::postalCode($typed, $about),
            default => WebAddress::resolve($typed),
        };
    }

    /**
     * The fields and rules for the social profile slots a business profile offers.
     *
     * @return array{fields: array<string, string>, rules: array<string, list<mixed>>}
     */
    public static function profileLinks(): array
    {
        $fields = $rules = [];
        foreach (TeamProfile::LINK_KEYS as $platform) {
            $fields["links.$platform"] = "social:$platform";
            $rules["links.$platform"] = ['nullable', 'string', 'max:255', new SocialProfileLink($platform)];
        }

        return ['fields' => $fields, 'rules' => $rules];
    }

    /**
     * The rule for a phone field; `$onRecord` is the number already stored, which may be kept even if it cannot be read.
     *
     * @return list<mixed>
     */
    public static function phone(?string $country = null, ?string $onRecord = null): array
    {
        return ['nullable', 'string', 'max:40', new PhoneNumber($country, $onRecord)];
    }

    /**
     * The rule for a country field; `$onRecord` is the value already stored, which may be kept even if the list does not know it.
     *
     * @return list<mixed>
     */
    public static function country(?string $onRecord = null, bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'max:60', new CountryName($onRecord)];
    }

    /**
     * The rule for any field read by {@see resolve()}: it passes what the reader could read and refuses the rest with
     * the reader's own message. `$onRecord` is the value already stored, which may be kept as it is.
     *
     * @return list<mixed>
     */
    public static function rule(string $kind, int $max, ?string $onRecord = null, bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'string', "max:$max", new Readable($kind, $onRecord)];
    }

    /** @return list<mixed> the rule for a website address field */
    public static function website(): array
    {
        return ['nullable', 'string', 'max:255', new WebAddressLink];
    }
}
