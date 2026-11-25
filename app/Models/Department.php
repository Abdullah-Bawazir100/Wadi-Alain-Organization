<?php

namespace App\Models;

use App\Shared\ActivityLog\Traits\HasActivityLog;
use Database\Factories\DepartmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    /** @use HasFactory<DepartmentFactory> */
    use HasActivityLog, HasFactory;

    protected $fillable = [
        'name',
        'description',
        'is_active',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    protected function activityLogName(): string
    {
        return 'departments';
    }

    protected function activityLogDescription(string $eventName): string
    {
        return match ($eventName) {
            'created' => "تم إنشاء القسم ({$this->name}).",
            'updated' => "تم تحديث القسم ({$this->name}).",
            'deleted' => "تم حذف القسم ({$this->name}).",
            default => parent::activityLogDescription($eventName),
        };
    }
}
