<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MedicalRecord extends Model
{
    protected $fillable = ['patient_id', 'doctor_id', 'facility_id', 'recorded_at', 'type', 'title', 'diagnosis', 'notes'];
    protected function casts(): array { return ['recorded_at' => 'datetime']; }
    public function patient() { return $this->belongsTo(PatientProfile::class, 'patient_id'); }
    public function doctor() { return $this->belongsTo(Doctor::class); }
    public function facility() { return $this->belongsTo(Facility::class); }
    public function prescriptions() { return $this->hasMany(Prescription::class); }
    public function attachments() { return $this->hasMany(RecordAttachment::class); }
}
