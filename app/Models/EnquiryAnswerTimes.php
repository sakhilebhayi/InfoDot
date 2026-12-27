<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * How long a business gives itself to answer a support request, in hours for each priority. None is suggested: a business that sets none has no
 * answer-by times and nothing is ever late.
 *
 * @property int $team_id
 * @property int|null $high
 * @property int|null $normal
 * @property int|null $low
 * @property bool $weekends
 */
class EnquiryAnswerTimes extends Model
{
    /** The lengths a business may choose, in hours. */
    public const CHOICES = [
        1 => '1 hour', 2 => '2 hours', 4 => '4 hours', 8 => '8 hours', 24 => '1 day', 48 => '2 days', 72 => '3 days', 120 => '5 days', 168 => '7 days', 336 => '14 days',
    ];

    protected $table = 'enquiry_answer_times';

    protected $fillable = ['high', 'normal', 'low', 'weekends'];

    protected $attributes = ['weekends' => true];

    protected function casts(): array
    {
        return ['high' => 'integer', 'normal' => 'integer', 'low' => 'integer', 'weekends' => 'boolean'];
    }
}
