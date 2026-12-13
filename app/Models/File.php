<?php

namespace App\Models;

use App\Models\Concerns\HasTeamScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A file a company keeps in InfoDot's own store: its name, size and path on the local disk, inside the company's folders
 * (see Obj and Folder). Deleting the record deletes the stored file.
 */
class File extends Model
{
    use HasFactory, HasTeamScope;

    protected $fillable = ['name', 'size', 'path'];

    public static function booted()
    {
        static::creating(function ($model) {
            $model->uuid = Str::uuid();
        });

        static::deleting(function ($model) {
            Storage::disk('local')->delete($model->path);
        });
    }
}
