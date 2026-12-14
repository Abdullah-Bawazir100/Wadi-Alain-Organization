<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class SharedLink extends Model
{
    use SoftDeletes;

    public const TYPE_FOLDER = 'folder';

    public const TYPE_FILE = 'file';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'token_hash',
        'token_encrypted',
        'title',
        'resource_type',
        'resource_id',
        'department_id',
        'created_by',
        'revoked_by',
        'expires_at',
        'revoked_at',
        'allow_view',
        'allow_download',
        'password_hash',
        'access_count',
        'download_count',
        'last_accessed_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'token_hash',
        'token_encrypted',
        'password_hash',
    ];

    protected $attributes = [
        'allow_view' => true,
        'allow_download' => true,
        'access_count' => 0,
        'download_count' => 0,
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $link): void {
            if (! is_string($link->uuid) || trim($link->uuid) === '') {
                $link->uuid = Str::uuid()->toString();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'resource_id' => 'integer',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_accessed_at' => 'datetime',
            'allow_view' => 'boolean',
            'allow_download' => 'boolean',
            'access_count' => 'integer',
            'download_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    /**
     * @return BelongsTo<Folder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class, 'resource_id');
    }

    /**
     * @return BelongsTo<File, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class, 'resource_id');
    }

    public function isRevoked(): bool
    {
        return ($this->getAttributes()['revoked_at'] ?? null) !== null;
    }

    public function isExpired(): bool
    {
        $raw = $this->getAttributes()['expires_at'] ?? null;

        if ($raw === null) {
            return false;
        }

        return Carbon::parse($raw)->isPast();
    }

    public function isActive(): bool
    {
        return ! $this->isRevoked() && ! $this->isExpired();
    }

    public function requiresPassword(): bool
    {
        return is_string($this->password_hash) && $this->password_hash !== '';
    }

    public function status(): string
    {
        if ($this->isRevoked()) {
            return 'revoked';
        }

        if ($this->isExpired()) {
            return 'expired';
        }

        return 'active';
    }
}
