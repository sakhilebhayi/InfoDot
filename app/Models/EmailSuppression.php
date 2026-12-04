<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An address that must not be emailed by the journey engine: it bounced, complained, or was added by hand. */
class EmailSuppression extends Model
{
    protected $guarded = [];

    public static function covers(string $email): bool
    {
        return static::query()->where('email', mb_strtolower(trim($email)))->exists();
    }
}
