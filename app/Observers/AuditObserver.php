<?php

namespace App\Observers;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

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

        if (isset($values['driver_license_id']) && is_string($values['driver_license_id']) && $values['driver_license_id'] !== '') {
            $raw = $values['driver_license_id'];
            $len = strlen($raw);
            $values['driver_license_id'] = $len <= 4
                ? str_repeat('*', $len)
                : str_repeat('*', max(4, $len - 4)).substr($raw, -4);
        }

        if (isset($values['driver_license_image']) && is_string($values['driver_license_image']) && $values['driver_license_image'] !== '') {
            $values['driver_license_image'] = '[REDACTED_PRIVATE_LICENSE_IMAGE]';
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function log(string $event, Model $model, ?array $oldValues, ?array $newValues): void
    {
        $userAgent = request()->userAgent();

        AuditLog::create([
            'user_id' => auth()->id(),
            'event' => $event,
            'auditable_type' => get_class($model),
            'auditable_id' => $model->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => request()->ip(),
            'user_agent' => $userAgent !== null ? Str::limit($userAgent, 255, '') : null,
        ]);
    }
}
