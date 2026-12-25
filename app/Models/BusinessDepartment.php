<?php

namespace App\Models;

use App\Services\Departments\DepartmentRecords;
use App\Support\Departments;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Business Operating System R1: a department a business has switched on (or off again), from the one list in config/departments.php. It may
 * be run inside another one, and it may be private: then only its people, the owner and the administrators see its processes and goals.
 * Changes go through DepartmentService, which keeps these rules.
 *
 * @property int $id
 * @property int $team_id
 * @property string $key
 * @property string|null $name
 * @property bool $enabled
 * @property string|null $joined_to
 * @property bool $private
 * @property-read Team $team
 * @property-read Collection<int, BusinessDepartmentPerson> $people
 */
class BusinessDepartment extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saved(fn () => app(DepartmentRecords::class)->forget());
        static::deleted(fn () => app(DepartmentRecords::class)->forget());
    }

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'private' => 'boolean'];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return HasMany<BusinessDepartmentPerson, $this> */
    public function people(): HasMany
    {
        return $this->hasMany(BusinessDepartmentPerson::class, 'department_id');
    }

    public function label(): string
    {
        return $this->name ?? Departments::all()[$this->key]['name'] ?? $this->key;
    }

    public function hasPerson(User $user): bool
    {
        return $this->people->contains(fn (BusinessDepartmentPerson $p) => (int) $p->user_id === (int) $user->id);
    }
}
