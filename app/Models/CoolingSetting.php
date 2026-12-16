<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CoolingSetting extends Model {
    protected $guarded = [];
    protected function casts(): array { return ['values' => 'array', 'history_revision' => 'integer']; }
    public static function current(): array {
        return (static::find(1) ?? new static())->effectiveValues();
    }
    public function effectiveValues(): array {
        return array_replace(config('cooling'), $this->values ?? [], [
            'version' => config('cooling.version'),
        ]);
    }
}
