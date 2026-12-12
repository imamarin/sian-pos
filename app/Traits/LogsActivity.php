<?php

namespace App\Traits;

use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Model;

trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::created(function (Model $model) {
            if (ActivityLogger::$suspended) {
                return;
            }

            $newValues = $model->filterActivityAttributes($model->getAttributes());
            $label = $model->getActivitySubjectLabel();
            $module = $model->getActivityModule();
            $entityName = $model->getActivityEntityName();

            ActivityLogger::log(
                module: $module,
                action: 'created',
                description: "Menambahkan {$entityName}: {$label}",
                subject: $model,
                oldValues: null,
                newValues: $newValues
            );
        });

        static::updated(function (Model $model) {
            if (ActivityLogger::$suspended) {
                return;
            }

            $changes = $model->filterActivityAttributes($model->getChanges());
            if (empty($changes)) {
                return;
            }

            $oldValues = [];
            foreach (array_keys($changes) as $key) {
                $oldValues[$key] = $model->getOriginal($key);
            }

            $label = $model->getActivitySubjectLabel();
            $module = $model->getActivityModule();
            $entityName = $model->getActivityEntityName();
            $customDesc = method_exists($model, 'describeActivityUpdate')
                ? $model->describeActivityUpdate($oldValues, $changes)
                : null;

            ActivityLogger::log(
                module: $module,
                action: 'updated',
                description: $customDesc ?: "Mengubah {$entityName}: {$label}",
                subject: $model,
                oldValues: $oldValues,
                newValues: $changes
            );
        });

        static::deleted(function (Model $model) {
            if (ActivityLogger::$suspended) {
                return;
            }

            $oldValues = $model->filterActivityAttributes($model->getOriginal());
            $label = $model->getActivitySubjectLabel();
            $module = $model->getActivityModule();
            $entityName = $model->getActivityEntityName();

            ActivityLogger::log(
                module: $module,
                action: 'deleted',
                description: "Menghapus {$entityName}: {$label}",
                subject: $model,
                oldValues: $oldValues,
                newValues: null
            );
        });
    }

    public function getActivityModule(): string
    {
        return property_exists($this, 'activityModule') ? (string) $this->activityModule : 'setting';
    }

    public function getActivityEntityName(): string
    {
        return property_exists($this, 'activityEntityName')
            ? (string) $this->activityEntityName
            : class_basename($this);
    }

    public function getActivitySubjectLabel(): string
    {
        foreach (['name', 'code', 'key', 'username', 'invoice_number'] as $field) {
            if (!empty($this->{$field})) {
                return (string) $this->{$field};
            }
        }

        return '#' . $this->getKey();
    }

    public function filterActivityAttributes(array $attributes): array
    {
        $defaultIgnored = ['created_at', 'updated_at', 'deleted_at', 'password', 'remember_token'];
        $extraIgnored = property_exists($this, 'activityIgnoredAttributes')
            ? (array) $this->activityIgnoredAttributes
            : [];
        $ignored = array_merge($defaultIgnored, $extraIgnored);

        $filtered = [];
        foreach ($attributes as $key => $val) {
            if (in_array($key, $ignored, true)) {
                continue;
            }
            $filtered[$key] = $val;
        }

        return $filtered;
    }
}

