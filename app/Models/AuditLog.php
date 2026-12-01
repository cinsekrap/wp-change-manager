<?php

namespace App\Models;

use App\Models\Concerns\TimestampsToTheMicrosecond;
use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use TimestampsToTheMicrosecond;

    protected $fillable = [
        'user_id',
        'action',
        'auditable_type',
        'auditable_id',
        'description',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function auditable()
    {
        return $this->morphTo();
    }

    /**
     * Scope to filter audit logs for a specific model instance.
     */
    public function scopeForModel($query, Model $model)
    {
        return $query->where('auditable_type', get_class($model))
                     ->where('auditable_id', $model->getKey());
    }
}
