<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Doctor extends Model
{
    protected $fillable = ['user_id', 'full_name', 'specialty_id', 'facility_id', 'avatar_path', 'bio', 'rating_average', 'reviews_count', 'is_active'];

    protected function casts(): array
    {
        return ['rating_average' => 'decimal:2', 'reviews_count' => 'integer', 'is_active' => 'boolean'];
    }

    public function user() { return $this->belongsTo(User::class); }
    public function specialty() { return $this->belongsTo(Specialty::class); }
    public function facility() { return $this->belongsTo(Facility::class); }
    public function scheduleRules() { return $this->hasMany(DoctorScheduleRule::class); }
    public function timeOffs() { return $this->hasMany(DoctorTimeOff::class); }
    public function appointments() { return $this->hasMany(Appointment::class); }
    public function medicalRecords() { return $this->hasMany(MedicalRecord::class); }
}
