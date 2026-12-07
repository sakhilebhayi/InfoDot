<?php

namespace App\Support\Capture;

use App\Models\TeamProfile;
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
     * message. Kinds are `web` and `social:<platform>`; a field name may use dots (`links.instagram`).
     *
     * @param  array<string, string>  $fields  field name => kind
     * @return array<string, Captured> field name => what became of it
     */
    public static function read(Request $request, array $fields): array
    {
        $input = $request->all();
        $captured = $changed = [];
        foreach ($fields as $field => $kind) {
            $typed = data_get($input, $field);
            // Only text is read; anything else is left for the field's rule to refuse.
            if (! is_string($typed)) {
                continue;
            }
            $result = str_starts_with($kind, 'social:') ? SocialProfile::resolve(substr($kind, 7), $typed) : WebAddress::resolve($typed);
            $captured[$field] = $result;
            if ($result->ok()) {
                data_set($input, $field, $result->value);
                $top = explode('.', $field)[0];
                $changed[$top] = $input[$top];
            }
        }
        $request->merge($changed);

        return $captured;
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

    /** @return list<mixed> the rule for a website address field */
    public static function website(): array
    {
        return ['nullable', 'string', 'max:255', new WebAddressLink];
    }
}
