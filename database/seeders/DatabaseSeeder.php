<?php

namespace Database\Seeders;

use App\Models\Allergy;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorScheduleRule;
use App\Models\Facility;
use App\Models\MedicalRecord;
use App\Models\PatientProfile;
use App\Models\Prescription;
use App\Models\Specialty;
use App\Models\TermsAcceptance;
use App\Models\User;
use App\Models\VitalMeasurement;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $cardiology = Specialty::firstOrCreate(
            ['name_ar' => 'القلب'],
            ['description' => 'تشخيص ومتابعة أمراض القلب والأوعية الدموية.'],
        );
        $general = Specialty::firstOrCreate(
            ['name_ar' => 'الطب العام'],
            ['description' => 'الرعاية الطبية الأولية والمتابعة العامة.'],
        );
        $rehab = Specialty::firstOrCreate(
            ['name_ar' => 'العلاج الفيزيائي'],
            ['description' => 'خطط تأهيل وتمارين ومتابعة الالتزام.'],
        );

        $clinic = Facility::firstOrCreate(['name' => 'مركز أخضر الطبي'], [
            'type' => 'clinic',
            'address' => 'دمشق، شارع الثورة',
            'phone' => '+963110000000',
            'location' => '33.5138,36.2765',
        ]);

        $patientUser = $this->user('أحمد محمد', 'ahmad@akdar.test', '+963991000001', 'patient');
        $secondPatientUser = $this->user('ليان خالد', 'layan@akdar.test', '+963991000002', 'patient');
        $doctorUser = $this->user('د. سارة الأحمد', 'sara@akdar.test', '+963991000010', 'doctor');
        $generalDoctorUser = $this->user('د. كريم الحسن', 'karim@akdar.test', '+963991000011', 'doctor');
        $trainerUser = $this->user('المدرب سامر ناصر', 'samer@akdar.test', '+963991000012', 'doctor');
        $this->user('مدير النظام', 'admin@akdar.test', '+963991000099', 'admin');

        $patient = PatientProfile::firstOrCreate(['user_id' => $patientUser->id], [
            'patient_number' => 'P-2026-000001',
            'birth_date' => '1992-05-12',
            'gender' => 'male',
            'blood_type' => 'O+',
            'height_cm' => 176,
            'weight_kg' => 74.5,
        ]);
        $secondPatient = PatientProfile::firstOrCreate(['user_id' => $secondPatientUser->id], [
            'patient_number' => 'P-2026-000002',
            'birth_date' => '1996-09-21',
            'gender' => 'female',
            'blood_type' => 'A+',
            'height_cm' => 164,
            'weight_kg' => 58.0,
        ]);

        $allergy = Allergy::firstOrCreate(['name' => 'البنسلين']);
        $patient->allergies()->syncWithoutDetaching([
            $allergy->id => ['reaction' => 'طفح جلدي', 'severity' => 'moderate', 'notes' => 'تم تسجيلها من المريض.'],
        ]);

        $cardiologist = Doctor::updateOrCreate(['user_id' => $doctorUser->id], [
            'full_name' => 'د. سارة الأحمد',
            'specialty_id' => $cardiology->id,
            'facility_id' => $clinic->id,
            'bio' => 'اختصاصية أمراض القلب والشرايين.',
            'rating_average' => 4.8,
            'reviews_count' => 126,
            'is_active' => true,
        ]);
        $generalDoctor = Doctor::updateOrCreate(['user_id' => $generalDoctorUser->id], [
            'full_name' => 'د. كريم الحسن',
            'specialty_id' => $general->id,
            'facility_id' => $clinic->id,
            'bio' => 'طبيب رعاية أولية ومتابعة عامة.',
            'rating_average' => 4.6,
            'reviews_count' => 88,
            'is_active' => true,
        ]);
        $trainer = Doctor::updateOrCreate(['user_id' => $trainerUser->id], [
            'full_name' => 'المدرب سامر ناصر',
            'specialty_id' => $rehab->id,
            'facility_id' => $clinic->id,
            'bio' => 'مدرب تأهيل ومتابعة التزام بالخطط العلاجية.',
            'rating_average' => 4.7,
            'reviews_count' => 54,
            'is_active' => true,
        ]);

        foreach ([$cardiologist, $generalDoctor, $trainer] as $doctor) {
            foreach (range(0, 6) as $weekday) {
                DoctorScheduleRule::updateOrCreate(
                    ['doctor_id' => $doctor->id, 'weekday' => $weekday, 'start_time' => '09:00:00'],
                    ['end_time' => '17:00:00', 'slot_duration_minutes' => 30],
                );
            }
        }

        $pending = now()->addDay()->startOfDay()->setTime(9, 30);
        Appointment::updateOrCreate(['patient_id' => $patient->id, 'doctor_id' => $cardiologist->id, 'starts_at' => $pending], [
            'facility_id' => $clinic->id,
            'ends_at' => $pending->copy()->addMinutes(30),
            'duration_minutes' => 30,
            'status' => 'pending',
            'reason' => 'استشارة قلب أولية',
        ]);

        $confirmed = now()->addDays(2)->startOfDay()->setTime(10, 30);
        Appointment::updateOrCreate(['patient_id' => $patient->id, 'doctor_id' => $cardiologist->id, 'starts_at' => $confirmed], [
            'facility_id' => $clinic->id,
            'ends_at' => $confirmed->copy()->addMinutes(30),
            'duration_minutes' => 30,
            'status' => 'confirmed',
            'reason' => 'متابعة ضغط القلب',
        ]);

        $trainerAppointment = now()->addDays(3)->startOfDay()->setTime(12, 0);
        Appointment::updateOrCreate(['patient_id' => $secondPatient->id, 'doctor_id' => $trainer->id, 'starts_at' => $trainerAppointment], [
            'facility_id' => $clinic->id,
            'ends_at' => $trainerAppointment->copy()->addMinutes(45),
            'duration_minutes' => 45,
            'status' => 'pending',
            'reason' => 'جلسة تقييم تأهيلي',
        ]);

        $past = now()->subDays(14)->startOfDay()->setTime(11, 0);
        Appointment::updateOrCreate(['patient_id' => $patient->id, 'doctor_id' => $generalDoctor->id, 'starts_at' => $past], [
            'facility_id' => $clinic->id,
            'ends_at' => $past->copy()->addMinutes(30),
            'duration_minutes' => 30,
            'status' => 'completed',
            'reason' => 'فحص دوري',
        ]);

        $record = MedicalRecord::firstOrCreate(['patient_id' => $patient->id, 'title' => 'فحص دوري للقلب'], [
            'doctor_id' => $cardiologist->id,
            'facility_id' => $clinic->id,
            'recorded_at' => now()->subDays(14),
            'type' => 'checkup',
            'diagnosis' => 'الحالة مستقرة.',
            'notes' => 'يوصى بالاستمرار على نمط حياة صحي وقياس الضغط دورياً.',
        ]);
        $prescription = Prescription::firstOrCreate(['medical_record_id' => $record->id], [
            'patient_id' => $patient->id,
            'doctor_id' => $cardiologist->id,
            'issued_at' => $record->recorded_at,
            'notes' => 'يؤخذ الدواء بعد الطعام.',
        ]);
        $prescription->items()->firstOrCreate(['medicine_name' => 'Aspirin'], [
            'dose' => '100 mg',
            'frequency' => 'مرة يومياً',
            'duration' => '30 يوماً',
            'instructions' => 'بعد الإفطار.',
        ]);

        $attachmentPath = 'records/'.$patient->patient_number.'/sample-result.txt';
        Storage::disk('local')->put($attachmentPath, 'Sample protected medical record attachment.');
        $record->attachments()->firstOrCreate(['path' => $attachmentPath], [
            'original_name' => 'نتيجة-الفحص.txt',
            'mime_type' => 'text/plain',
            'size' => Storage::disk('local')->size($attachmentPath),
        ]);

        VitalMeasurement::firstOrCreate(['patient_id' => $patient->id, 'type' => 'steps', 'measured_at' => now()->subHour()], ['value' => 8432, 'unit' => 'steps', 'source' => 'device']);
        VitalMeasurement::firstOrCreate(['patient_id' => $patient->id, 'type' => 'heart_rate', 'measured_at' => now()->subMinutes(30)], ['value' => 72, 'unit' => 'bpm', 'source' => 'device']);
        VitalMeasurement::firstOrCreate(['patient_id' => $secondPatient->id, 'type' => 'steps', 'measured_at' => now()->subHours(2)], ['value' => 6120, 'unit' => 'steps', 'source' => 'device']);

        TermsAcceptance::firstOrCreate(['user_id' => $patientUser->id, 'terms_version' => 'v1'], ['accepted_at' => now(), 'ip_address' => '127.0.0.1']);
        TermsAcceptance::firstOrCreate(['user_id' => $secondPatientUser->id, 'terms_version' => 'v1'], ['accepted_at' => now(), 'ip_address' => '127.0.0.1']);

        if (! DB::table('notifications')->where('notifiable_id', $patientUser->id)->exists()) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => 'App\\Notifications\\AppointmentReminder',
                'notifiable_type' => User::class,
                'notifiable_id' => $patientUser->id,
                'data' => json_encode(['title' => 'تذكير بموعدك', 'body' => 'لديك موعد قادم مع د. سارة الأحمد.'], JSON_UNESCAPED_UNICODE),
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function user(string $name, string $email, string $phone, string $role): User
    {
        return User::updateOrCreate(['email' => $email], [
            'name' => $name,
            'phone' => $phone,
            'password' => Hash::make('Password123!'),
            'role' => $role,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }
}
