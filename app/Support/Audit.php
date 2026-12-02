<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class Audit
{
    public static function log(Request $request, string $action, Model $model, ?array $old = null, ?array $new = null): void
    {
        // The actor comes from the login token, so it cannot be faked from the browser
        $actor = $request->user();

        AuditLog::create([
            'action' => $action,
            'entity' => class_basename($model),
            'entity_id' => $model->getKey(),
            'emp_id' => $model->emp_id,
            'employee_name' => $model->employee_name,
            'year' => $model->year,
            'actor_emp_id' => Str::limit((string) $actor?->emp_id, 20, ''),
            'actor_name' => Str::limit((string) $actor?->fullName(), 255, ''),
            'actor_username' => Str::limit((string) $actor?->username, 100, ''),
            'ip' => $request->ip(),
            'old_values' => $old,
            'new_values' => $new,
        ]);
    }
}
