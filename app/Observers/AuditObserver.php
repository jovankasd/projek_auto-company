<?php

namespace App\Observers;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

class AuditObserver
{
    public function created(Model $model): void
    {
        $this->log('created', $model, null, $this->sanitize($model->toArray()));
    }

    public function updated(Model $model): void
    {
        $changes = $model->getChanges();
        if (empty($changes)) {
            $changes = $model->getDirty();
        }
        unset($changes['updated_at']);

        if (empty($changes)) {
            return;
        }

        $oldValues = array_intersect_key($model->getOriginal(), $changes);
        $this->log('updated', $model, $this->sanitize($oldValues), $this->sanitize($changes));
    }

    public function deleted(Model $model): void
    {
        $this->log('deleted', $model, $this->sanitize($model->toArray()), null);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function sanitize(array $values): array
    {
        unset($values['password'], $values['remember_token']);

        return $values;
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function log(string $event, Model $model, ?array $oldValues, ?array $newValues): void
    {
        AuditLog::create([
            'user_id' => auth()->id(),
            'event' => $event,
            'auditable_type' => get_class($model),
            'auditable_id' => $model->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }
}
