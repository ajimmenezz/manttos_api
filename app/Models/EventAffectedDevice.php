<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Dispositivo afectado por una falla masiva (con o sin evento propio). */
class EventAffectedDevice extends Model
{
    protected $fillable = ['event_id', 'device_id', 'label', 'panel', 'lazo', 'direccion', 'tipo', 'occurred_at', 'restored_at'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'restored_at' => 'datetime'];
    }

    public function event()  { return $this->belongsTo(Event::class); }
    public function device() { return $this->belongsTo(Device::class); }
}
