<?php

namespace App\Models;

use App\Shared\ActivityLog\Traits\HasActivityLog;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Ai\Models\Conversation;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasActivityLog, HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected string $guard_name = 'sanctum';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'phone',
        'user_name',
        'email',
        'image',
        'password',
        'is_active',
        'must_change_password',
        'last_login_at',
    ];

    protected $attributes = [
        'is_active' => true,
        'must_change_password' => true,
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'password' => 'hashed',
        ];
    }

    /**
     * @return BelongsToMany<Department, $this>
     */
    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class, 'departments_users')
            ->withPivot('is_active')
            ->withTimestamps();
    }

    /**
     * @return HasMany<UserAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(UserAttachment::class);
    }

    /**
     * @return MorphMany<Conversation, $this>
     */
    public function conversations(): MorphMany
    {
        return $this->morphMany(Conversation::class, 'participant');
    }

    protected function activityLogName(): string
    {
        return 'users';
    }

    protected function activityLogDescription(string $eventName): string
    {
        return match ($eventName) {
            'created' => "تم إنشاء المستخدم ({$this->name}).",
            'updated' => "تم تحديث بيانات المستخدم ({$this->name}).",
            'deleted' => "تم حذف المستخدم ({$this->name}).",
            default => "تم تنفيذ العملية ({$eventName}) في {$this->activityLogName()}.",
        };
    }
}
