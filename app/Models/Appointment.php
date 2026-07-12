<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Appointment extends Model
{
    protected $fillable = ['patient_id', 'doctor_id', 'facility_id', 'starts_at', 'ends_at', 'duration_minutes', 'status', 'reason', 'cancelled_at', 'cancellation_reason'];
    protected function casts(): array { return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'cancelled_at' => 'datetime', 'duration_minutes' => 'integer']; }
    public function patient() { return $this->belongsTo(PatientProfile::class, 'patient_id'); }
    public function doctor() { return $this->belongsTo(Doctor::class); }
    public function facility() { return $this->belongsTo(Facility::class); }
}
