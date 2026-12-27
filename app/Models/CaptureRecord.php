<?php

namespace App\Models;

use App\Support\Capture\Captured;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What a person typed into a field, kept beside the standard form that was stored in its place. Written only
 * when the two differ. Append-only: it answers "what did they enter?" if a stored value is ever questioned.
 *
 * @property int $id
 * @property int|null $team_id
 * @property int|null $user_id
 * @property string $form
 * @property string $field
 * @property string $typed
 * @property string $stored
 * @property Carbon|null $created_at
 */
class CaptureRecord extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Keep the typed text of every field whose stored form differs from it.
     *
     * @param  array<string, Captured>  $captured  field name => what became of it
     */
    public static function keep(string $form, ?Team $team, ?User $user, array $captured): void
    {
        // The save went through, so what an earlier, refused save typed has been used or is no longer wanted.
        if (request()->hasSession()) {
            request()->session()->forget('capture.typed');
        }
        foreach ($captured as $field => $result) {
            if ($result->changed()) {
                static::create([
                    'team_id' => $team?->id, 'user_id' => $user?->id, 'form' => $form, 'field' => $field,
                    'typed' => mb_substr($result->typed, 0, 500), 'stored' => mb_substr((string) $result->value, 0, 500),
                ]);
            }
        }
    }
}
