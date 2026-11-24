<?php

namespace App\Modules\ActivityLogs\Presentation\API\Resources;

use App\Shared\ActivityLog\Enums\ActivityEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActivityLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $changes = $this->attribute_changes?->toArray();
        $properties = $this->properties?->toArray();

        return [
            'id' => $this->id,
            'module' => $this->log_name,
            'event' => ActivityEvent::labelFor($this->event),
            'description' => $this->description,
            'subject' => $this->subject_type ? [
                'type' => class_basename($this->subject_type),
                'id' => $this->subject_id,
            ] : null,
            'causer' => $this->causer_type ? [
                'type' => class_basename($this->causer_type),
                'id' => $this->causer_id,
                'name' => $this->whenLoaded('causer', fn () => $this->causer?->name),
            ] : null,
            'changes' => ! empty($changes) ? $changes : null,
            'properties' => ! empty($properties) ? $properties : null,
            'created_at' => $this->created_at?->toISOString(),
            'time_ago' => $this->created_at?->copy()->locale('ar')->diffForHumans(),
        ];
    }
}
