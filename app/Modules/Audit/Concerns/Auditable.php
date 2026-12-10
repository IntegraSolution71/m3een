<?php

namespace App\Modules\Audit\Concerns;

use App\Modules\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * Records created, updated and deleted events of a model in the audit log,
 * with the changed attributes before and after. Hidden attributes are
 * never recorded.
 *
 * @mixin Model
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model) {
            app(AuditLogger::class)->record(
                $model->getTable().'.created',
                $model,
                after: static::auditValues($model, $model->getAttributes()),
            );
        });

        static::updated(function (Model $model) {
            $changes = static::auditValues($model, $model->getChanges());

            if ($changes === []) {
                return;
            }

            app(AuditLogger::class)->record(
                $model->getTable().'.updated',
                $model,
                before: array_intersect_key(static::auditValues($model, $model->getOriginal()), $changes),
                after: $changes,
            );
        });

        static::deleted(function (Model $model) {
            app(AuditLogger::class)->record(
                $model->getTable().'.deleted',
                $model,
                before: static::auditValues($model, $model->getAttributes()),
            );
        });
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected static function auditValues(Model $model, array $values): array
    {
        $values = array_diff_key($values, array_flip([...$model->getHidden(), 'created_at', 'updated_at']));

        return array_map(
            fn ($value) => is_string($value) && json_validate($value) && str_starts_with(ltrim($value), '{')
                ? json_decode($value, true)
                : $value,
            $values,
        );
    }
}
