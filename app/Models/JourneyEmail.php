<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int|null $sent
 * @property int|null $failed
 * @property string $sequence
 * @property string $step
 * @property string $status
 * @property int $attempts
 *
 * One journey email to one person: written once per person, sequence and step, so the same email can never go twice.
 */
class JourneyEmail extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }
}
