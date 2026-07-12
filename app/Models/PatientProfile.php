<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PatientProfile extends Model
{
    protected $fillable = ['user_id', 'patient_number', 'avatar_path', 'birth_date', 'gender', 'blood_type', 'height_cm', 'weight_kg'];

    protected function casts(): array
    {
        return ['birth_date' => 'date', 'height_cm' => 'integer', 'weight_kg' => 'decimal:2'];
    }

    public function user() { return $this->belongsTo(User::class); }
    public function allergies() { return $this->belongsToMany(Allergy::class, 'patient_allergies')->withPivot(['reaction', 'severity', 'notes'])->withTimestamps(); }
    public function appointments() { return $this->hasMany(Appointment::class, 'patient_id'); }
    public function medicalRecords() { return $this->hasMany(MedicalRecord::class, 'patient_id'); }
    public function vitalMeasurements() { return $this->hasMany(VitalMeasurement::class, 'patient_id'); }
}
