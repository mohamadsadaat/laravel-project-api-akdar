<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Prescription extends Model
{
    protected $fillable = ['medical_record_id', 'patient_id', 'doctor_id', 'issued_at', 'notes'];
    protected function casts(): array { return ['issued_at' => 'datetime']; }
    public function medicalRecord() { return $this->belongsTo(MedicalRecord::class); }
    public function patient() { return $this->belongsTo(PatientProfile::class, 'patient_id'); }
    public function doctor() { return $this->belongsTo(Doctor::class); }
    public function items() { return $this->hasMany(PrescriptionItem::class); }
}
