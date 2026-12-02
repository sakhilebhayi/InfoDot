<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Idea-finder answers and the packs they matched, kept only because the person chose to save them (R-76 P2, POPIA). */
class IdeaFinderResult extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['answers' => 'array', 'pack_slugs' => 'array', 'created_at' => 'datetime'];
    }
}
