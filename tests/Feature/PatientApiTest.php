<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorScheduleRule;
use App\Models\Facility;
use App\Models\MedicalRecord;
use App\Models\PatientProfile;
use App\Models\Specialty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatientApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_patient_can_register_and_receives_a_bearer_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'مريض جديد',
            'email' => 'new.patient@example.test',
            'phone' => '+963991999999',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'accepted_terms' => true,
        ]);

        $response->assertCreated()->assertJsonPath('token_type', 'Bearer')->assertJsonPath('data.user.role', 'patient');
        $this->assertDatabaseHas('patient_profiles', ['patient_number' => 'P-'.now()->format('Y').'-000001']);
        $this->assertDatabaseHas('terms_acceptances', ['terms_version' => 'v1']);
    }

    public function test_booking_conflict_returns_standard_validation_error(): void
    {
        [$patient] = $this->patient();
        $doctor = $this->doctor();
        $startsAt = now()->addDays(3)->startOfDay()->setTime(9, 0);
        DoctorScheduleRule::create(['doctor_id' => $doctor->id, 'weekday' => $startsAt->dayOfWeek, 'start_time' => '09:00:00', 'end_time' => '17:00:00', 'slot_duration_minutes' => 30]);
        $token = $patient->user->createToken('test')->plainTextToken;
        $payload = ['doctor_id' => $doctor->id, 'starts_at' => $startsAt->toIso8601String(), 'duration_minutes' => 30, 'reason' => 'اختبار'];

        $this->withToken($token)->postJson('/api/v1/appointments', $payload)->assertCreated();
        $this->withToken($token)->postJson('/api/v1/appointments', $payload)->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $this->assertSame(1, Appointment::count());
    }

    public function test_patient_cannot_read_another_patients_medical_record(): void
    {
        [$owner] = $this->patient();
        [$other] = $this->patient();
        $doctor = $this->doctor();
        $record = MedicalRecord::create([
            'patient_id' => $owner->id, 'doctor_id' => $doctor->id, 'facility_id' => $doctor->facility_id,
            'recorded_at' => now(), 'type' => 'visit', 'title' => 'خاص',
        ]);
        $token = $other->user->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson("/api/v1/medical-records/{$record->id}")->assertNotFound();
    }

    private function patient(): array
    {
        $user = User::factory()->create();
        $profile = PatientProfile::create(['user_id' => $user->id, 'patient_number' => 'P-'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT)]);

        return [$profile, $user];
    }

    private function doctor(): Doctor
    {
        $specialty = Specialty::firstOrCreate(['name_ar' => 'القلب']);
        $facility = Facility::firstOrCreate(['name' => 'العيادة'], ['type' => 'clinic']);

        return Doctor::firstOrCreate(['full_name' => 'د. اختبار'], [
            'specialty_id' => $specialty->id, 'facility_id' => $facility->id, 'is_active' => true,
        ]);
    }
}
