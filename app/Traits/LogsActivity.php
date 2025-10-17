<?php

namespace App\Traits;

use App\Models\ActivityLog;
use Illuminate\Support\Facades\Auth;

trait LogsActivity
{
    public static function bootLogsActivity()
    {
        static::created(function ($model) {
            $model->createActivityLog('create');
        });
        static::updated(function ($model) {
            $model->createActivityLog('update');
        });
        static::deleted(function ($model) {
            $model->createActivityLog('delete');
        });
    }

    /**
     * Helper to create a log entry for this model.
     */
    public function createActivityLog(string $action)
    {
        $user = Auth::user();
        ActivityLog::create([
            'user_id' => $user?->id,
            'action_type' => $action,
            'model_type' => get_class($this),
            'model_id' => $this->id,
            'title' => ucfirst($action).' '.class_basename($this),
            'description' => $this->generateDescription($action),
            'meta' => $this->getLogMetadata($action),
            'ip_address' => request()->ip() ?? null,
            'user_agent' => request()->userAgent() ?? null,
        ]);
    }

    /**
     * Generate a human-friendly description.
     */
    protected function generateDescription(string $action): string
    {
        $name = $this->name ?? $this->title ?? $this->id;
        return ucfirst($action).' '.class_basename($this).' ('.$name.')';
    }

    /**
     * Include key info about this model (for dashboard viewing).
     */
    protected function getLogMetadata(string $action): array
    {
        $attributes = $this->getAttributes();
        return [
            'id' => $this->id,
            'action' => $action,
            'attributes' => $attributes,
            'changed' => $this->wasChanged() ? $this->getChanges() : [],
        ];
    }
}
