<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorScheduleRule;
use App\Models\Facility;
use App\Models\PatientProfile;
use App\Models\Specialty;
use App\Models\User;
use App\Support\ApiData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminDashboardController extends Controller
{
    public function createSpecialty(Request $request)
    {
        $data = $request->validate([
            'name_ar' => ['required', 'string', 'max:255', 'unique:specialties,name_ar'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $specialty = Specialty::create($data);

        return response()->json(['data' => $specialty], 201);
    }

    public function createFacility(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:1000'],
            'phone' => ['nullable', 'string', 'max:32'],
            'location' => ['nullable', 'string', 'max:1000'],
        ]);

        $facility = Facility::create($data);

        return response()->json(['data' => $facility], 201);
    }

    public function overview()
    {
        $appointments = Appointment::query();

        return response()->json(['data' => [
            'stats' => [
                'users' => User::count(),
                'patients' => PatientProfile::count(),
                'doctors' => Doctor::count(),
                'active_doctors' => Doctor::where('is_active', true)->count(),
                'appointments' => Appointment::count(),
                'pending_appointments' => (clone $appointments)->where('status', 'pending')->count(),
                'completed_appointments' => (clone $appointments)->where('status', 'completed')->count(),
                'cancelled_appointments' => (clone $appointments)->where('status', 'cancelled')->count(),
            ],
            'recent_appointments' => Appointment::with(['patient.user', 'doctor.specialty', 'doctor.facility', 'facility'])
                ->orderByDesc('starts_at')
                ->limit(8)
                ->get()
                ->map(fn (Appointment $appointment) => ApiData::staffAppointment($appointment))
                ->values(),
        ]]);
    }

    public function users(Request $request)
    {
        $data = $request->validate([
            'role' => ['nullable', Rule::in(['patient', 'doctor', 'admin'])],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'suspended'])],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $users = User::query()
            ->with(['patientProfile', 'doctor.specialty'])
            ->when($data['role'] ?? null, fn ($query, $role) => $query->where('role', $role))
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($data['search'] ?? null, fn ($query, $search) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            }))
            ->orderByDesc('created_at')
            ->paginate($data['per_page'] ?? 30)
            ->withQueryString();

        return response()->json(ApiData::paginated($users, fn (User $user) => [
            ...ApiData::user($user),
            'patient_profile' => $user->patientProfile ? ApiData::profile($user->patientProfile) : null,
            'doctor' => $user->doctor ? ApiData::doctor($user->doctor) : null,
        ]));
    }

    public function updateUser(Request $request, User $user)
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['active', 'inactive', 'suspended'])],
            'role' => ['nullable', Rule::in(['patient', 'doctor', 'admin'])],
        ]);

        abort_if($request->user()->id === $user->id && ($data['status'] ?? 'active') !== 'active', 422, 'You cannot deactivate your current account.');

        $user->update(array_filter($data, fn ($value) => $value !== null));

        return response()->json(['data' => ApiData::user($user->refresh())]);
    }

    public function appointments(Request $request)
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'confirmed', 'completed', 'cancelled', 'no_show'])],
            'doctor_id' => ['nullable', 'integer', 'exists:doctors,id'],
            'patient_id' => ['nullable', 'integer', 'exists:patient_profiles,id'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $appointments = Appointment::query()
            ->with(['patient.user', 'doctor.specialty', 'doctor.facility', 'facility'])
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($data['doctor_id'] ?? null, fn ($query, $doctorId) => $query->where('doctor_id', $doctorId))
            ->when($data['patient_id'] ?? null, fn ($query, $patientId) => $query->where('patient_id', $patientId))
            ->orderByDesc('starts_at')
            ->paginate($data['per_page'] ?? 30)
            ->withQueryString();

        return response()->json(ApiData::paginated($appointments, fn (Appointment $appointment) => ApiData::staffAppointment($appointment)));
    }

    public function doctors(Request $request)
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $doctors = Doctor::query()
            ->with(['user', 'specialty', 'facility'])
            ->when(array_key_exists('is_active', $data), fn ($query) => $query->where('is_active', (bool) $data['is_active']))
            ->when($data['search'] ?? null, fn ($query, $search) => $query->where(function ($query) use ($search): void {
                $query->where('full_name', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('email', 'like', "%{$search}%"))
                    ->orWhereHas('specialty', fn ($specialtyQuery) => $specialtyQuery->where('name_ar', 'like', "%{$search}%"));
            }))
            ->orderBy('full_name')
            ->paginate($data['per_page'] ?? 30)
            ->withQueryString();

        return response()->json(ApiData::paginated($doctors, fn (Doctor $doctor) => [
            ...ApiData::doctor($doctor),
            'user' => $doctor->user ? ApiData::user($doctor->user) : null,
        ]));
    }

    public function createDoctor(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:32', 'unique:users,phone'],
            'password' => ['nullable', 'string', 'min:8', 'max:255'],
            'specialty_id' => ['required', 'integer', 'exists:specialties,id'],
            'facility_id' => ['required', 'integer', 'exists:facilities,id'],
            'bio' => ['nullable', 'string', 'max:4000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $doctor = DB::transaction(function () use ($data): Doctor {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => $data['password'] ?? 'Password123!',
                'role' => 'doctor',
                'status' => 'active',
            ]);

            $doctor = Doctor::create([
                'user_id' => $user->id,
                'full_name' => $data['name'],
                'specialty_id' => $data['specialty_id'],
                'facility_id' => $data['facility_id'],
                'bio' => $data['bio'] ?? null,
                'rating_average' => 0,
                'reviews_count' => 0,
                'is_active' => $data['is_active'] ?? true,
            ]);

            for ($weekday = 0; $weekday <= 4; $weekday += 1) {
                DoctorScheduleRule::create([
                    'doctor_id' => $doctor->id,
                    'weekday' => $weekday,
                    'start_time' => '09:00:00',
                    'end_time' => '15:00:00',
                    'slot_duration_minutes' => 30,
                ]);
            }

            return $doctor;
        });

        $doctor->load(['user', 'specialty', 'facility']);

        return response()->json(['data' => [
            ...ApiData::doctor($doctor),
            'user' => $doctor->user ? ApiData::user($doctor->user) : null,
        ]], 201);
    }

    public function updateDoctor(Request $request, Doctor $doctor)
    {
        $data = $request->validate([
            'full_name' => ['nullable', 'string', 'max:255'],
            'specialty_id' => ['nullable', 'integer', 'exists:specialties,id'],
            'facility_id' => ['nullable', 'integer', 'exists:facilities,id'],
            'bio' => ['nullable', 'string', 'max:4000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $doctor->update(array_filter($data, fn ($value) => $value !== null));
        $doctor->load(['user', 'specialty', 'facility']);

        return response()->json(['data' => [
            ...ApiData::doctor($doctor),
            'user' => $doctor->user ? ApiData::user($doctor->user) : null,
        ]]);
    }

    public function catalogs()
    {
        return response()->json(['data' => [
            'specialties' => Specialty::orderBy('name_ar')->get(['id', 'name_ar', 'description']),
            'facilities' => Facility::orderBy('name')->get(['id', 'name', 'type', 'address', 'phone', 'location']),
        ]]);
    }

    public function upsertSpecialty(Request $request)
    {
        $data = $request->validate([
            'id' => ['nullable', 'integer', 'exists:specialties,id'],
            'name_ar' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $specialty = Specialty::updateOrCreate(
            ['id' => $data['id'] ?? null],
            ['name_ar' => $data['name_ar'], 'description' => $data['description'] ?? null],
        );

        return response()->json(['data' => $specialty]);
    }

    public function supportSummary()
    {
        return response()->json(['data' => [
            'open_tickets' => 0,
            'faq_items' => [
                ['question' => 'How does booking work?', 'answer' => 'Patients request an appointment and doctors confirm it from the dashboard.'],
                ['question' => 'Can admin change account status?', 'answer' => 'Yes, active, inactive, and suspended statuses are available.'],
            ],
            'audit_log_hint' => 'Audit log storage is ready to add as a separate table when destructive admin actions expand.',
        ]]);
    }
}
