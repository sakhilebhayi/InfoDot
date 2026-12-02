<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A business that will not work with an earner again, or an earner who will not see a business's gigs again (R-76 P1). */
class GigBlock extends Model
{
    protected $guarded = [];
}
