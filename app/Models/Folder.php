<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Folder extends Model
{
    use SoftDeletes;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'department_id',
        'parent_id',
        'created_by',
        'deleted_by',
        'deleted_with_parent',
    ];

    protected $attributes = [
        'deleted_with_parent' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deleted_with_parent' => 'boolean',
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
     * @return BelongsTo<Folder, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Folder, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Recursively eager-load nested subfolders across all levels without N+1 queries.
     *
     * @return HasMany<Folder, $this>
     */
    public function childrenRecursive(): HasMany
    {
        return $this->children()
            ->with(['department:id,name,is_active', 'creator:id,name', 'childrenRecursive'])
            ->withCount(['children', 'files'])
            ->orderBy('name');
    }

    /**
     * Recursively eager-load cascade-trashed nested subfolders for Recycle Bin inspection.
     *
     * @return HasMany<Folder, $this>
     */
    public function childrenRecursiveWithTrashed(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')
            ->onlyTrashed()
            ->where('deleted_with_parent', true)
            ->with([
                'department:id,name,is_active',
                'creator:id,name',
                'deletedBy:id,name',
                'childrenRecursiveWithTrashed',
                'filesWithTrashed',
            ])
            ->orderBy('name');
    }

    /**
     * @return HasMany<File, $this>
     */
    public function filesWithTrashed(): HasMany
    {
        return $this->hasMany(File::class, 'folder_id')
            ->onlyTrashed()
            ->where('deleted_with_parent', true)
            ->with(['uploader:id,name', 'deletedBy:id,name'])
            ->latest('id');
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
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /**
     * @return HasMany<File, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(File::class, 'folder_id');
    }

    /**
     * @return HasMany<SharedLink, $this>
     */
    public function sharedLinks(): HasMany
    {
        return $this->hasMany(SharedLink::class, 'resource_id')
            ->where('resource_type', SharedLink::TYPE_FOLDER);
    }
}
