<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VitalMeasurement extends Model
{
    protected $fillable = ['patient_id', 'type', 'value', 'unit', 'measured_at', 'source'];
    protected function casts(): array { return ['value' => 'decimal:3', 'measured_at' => 'datetime']; }
    public function patient() { return $this->belongsTo(PatientProfile::class, 'patient_id'); }
}
