<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DoctorScheduleRule extends Model
{
    protected $fillable = ['doctor_id', 'weekday', 'start_time', 'end_time', 'slot_duration_minutes'];
    protected function casts(): array { return ['weekday' => 'integer', 'slot_duration_minutes' => 'integer']; }
    public function doctor() { return $this->belongsTo(Doctor::class); }
}
