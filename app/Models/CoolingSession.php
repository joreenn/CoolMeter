<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CoolingSession extends Model {
    use SoftDeletes;

    protected $guarded = [];
    protected $appends = ['revision'];
    protected $hidden = ['deleted_at', 'lifecycle_version'];
    protected function casts(): array {
        return ['started_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime',
            'eco_at' => 'immutable_datetime', 'assumptions' => 'array', 'estimate' => 'array',
            'temperature_changes' => 'array', 'eco_changes' => 'array', 'temperature' => 'integer',
            'deleted_at' => 'immutable_datetime', 'lifecycle_version' => 'integer'];
    }

    public function getRevisionAttribute(): string
    {
        $values = [];
        foreach (['id', 'started_at', 'ended_at', 'eco_at', 'temperature', 'room_heat', 'fan',
            'notes', 'temperature_changes', 'eco_changes', 'assumptions', 'estimate',
            'started_by_name', 'stopped_by_name', 'logged_by_name'] as $field) {
            $value = $this->getAttribute($field);
            if ($value instanceof \DateTimeInterface) {
                $value = $value->format('Y-m-d H:i:s');
            }
            $values[$field] = $value;
        }

        // A delete or restore invalidates old revisions even if it happens in the same second.
        if ($this->lifecycle_version > 0) {
            $values['lifecycle_version'] = $this->lifecycle_version;
        }

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }
}
