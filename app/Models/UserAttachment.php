<?php

namespace App\Models;

use App\Shared\ActivityLog\Traits\HasActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAttachment extends Model
{
    use HasActivityLog;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'name',
        'file_path',
        'uploaded_by',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    protected function activityLogName(): string
    {
        return 'user_attachments';
    }

    protected function activityLogDescription(string $eventName): string
    {
        $ownerName = $this->user?->name;
        $actorName = auth()->user()?->name;

        if ($actorName === null && $eventName === 'created') {
            $actorName = $this->uploader?->name;
        }

        $targetSuffix = $ownerName !== null ? " للمستخدم ({$ownerName})" : '';
        $actorSuffix = $actorName !== null ? " بواسطة ({$actorName})" : '';

        return match ($eventName) {
            'created' => "تم إضافة المرفق ({$this->name}){$targetSuffix}{$actorSuffix}.",
            'updated' => "تم تحديث المرفق ({$this->name}){$targetSuffix}{$actorSuffix}.",
            'deleted' => "تم حذف المرفق ({$this->name}){$targetSuffix}{$actorSuffix}.",
            default => "تم تنفيذ العملية ({$eventName}) في {$this->activityLogName()}.",
        };
    }
}
