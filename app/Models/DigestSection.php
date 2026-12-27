<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One section of a digest edition (main, useful, happening, action). Its link stays on InfoDot or a Dot platform; outside sources go in source_url. */
class DigestSection extends Model
{
    protected $guarded = [];

    /** @return BelongsTo<DigestEdition, $this> */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(DigestEdition::class, 'digest_edition_id');
    }

    /** The link with the campaign tags InfoDot already records on arrival (App\Http\Middleware\CaptureAcquisition). */
    public function trackedUrl(string $medium, string $campaign): ?string
    {
        if (blank($this->link_url)) {
            return null;
        }
        $url = str_starts_with((string) $this->link_url, '/') ? url((string) $this->link_url) : (string) $this->link_url;

        [$url, $fragment] = array_pad(explode('#', $url, 2), 2, null);

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query(['utm_source' => 'digest', 'utm_medium' => $medium, 'utm_campaign' => $campaign])
            .($fragment !== null ? '#'.$fragment : '');
    }
}
