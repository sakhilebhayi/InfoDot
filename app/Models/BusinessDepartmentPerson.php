<?php

namespace App\Models;

use App\Services\Departments\DepartmentRecords;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone in a department. A person may be in several; a department has at most one head.
 *
 * @property int $id
 * @property int $department_id
 * @property int $user_id
 * @property bool $is_head
 * @property-read BusinessDepartment $department
 * @property-read User $user
 */
class BusinessDepartmentPerson extends Model
{
    protected $table = 'business_department_people';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::saved(fn () => app(DepartmentRecords::class)->forget());
        static::deleted(fn () => app(DepartmentRecords::class)->forget());
    }

    protected function casts(): array
    {
        return ['is_head' => 'boolean'];
    }

    /** @return BelongsTo<BusinessDepartment, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(BusinessDepartment::class, 'department_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
