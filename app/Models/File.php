<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class File extends Model
{
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_UPLOADING = 'uploading';

    public const STATUS_UPLOADED = 'uploaded';

    public const STATUS_FAILED = 'failed';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'original_name',
        'storage_key',
        'thumbnail_key',
        'bucket',
        'mime_type',
        'extension',
        'status',
        'size',
        'folder_id',
        'uploaded_by',
        'deleted_by',
        'deleted_with_parent',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'size' => 0,
        'deleted_with_parent' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'deleted_with_parent' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Folder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class, 'folder_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * @return HasMany<SharedLink, $this>
     */
    public function sharedLinks(): HasMany
    {
        return $this->hasMany(SharedLink::class, 'resource_id')
            ->where('resource_type', SharedLink::TYPE_FILE);
    }
}
