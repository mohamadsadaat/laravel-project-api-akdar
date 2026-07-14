<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\DoctorScheduleRule;
use App\Models\DoctorTimeOff;
use App\Models\MedicalRecord;
use App\Models\PatientProfile;
use App\Models\VitalMeasurement;
use App\Support\ApiData;
use App\Support\AppointmentAvailability;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DoctorDashboardController extends Controller
{
    public function overview(Request $request)
    {
        $doctor = $this->doctorFor($request);

        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();

        $base = Appointment::query()->where('doctor_id', $doctor->id);

        $nextAppointments = (clone $base)->with(['patient.user', 'doctor.specialty', 'doctor.facility', 'facility'])
            ->whereIn('status', ['pending', 'confirmed'])
            ->where('starts_at', '>=', now())
            ->orderBy('starts_at')
            ->limit(6)
            ->get();

        return response()->json(['data' => [
            'doctor' => ApiData::doctor($doctor),
            'stats' => [
                'today' => (clone $base)->whereBetween('starts_at', [$todayStart, $todayEnd])->count(),
                'pending' => (clone $base)->where('status', 'pending')->count(),
                'confirmed' => (clone $base)->where('status', 'confirmed')->count(),
                'completed' => (clone $base)->where('status', 'completed')->count(),
                'cancelled' => (clone $base)->where('status', 'cancelled')->count(),
                'active_patients' => (clone $base)->distinct('patient_id')->count('patient_id'),
            ],
            'next_appointments' => $nextAppointments->map(fn (Appointment $appointment) => ApiData::staffAppointment($appointment))->values(),
        ]]);
    }

    public function appointments(Request $request)
    {
        $doctor = $this->doctorFor($request);
        $data = $request->validate([
            'scope' => ['nullable', Rule::in(['today', 'upcoming', 'past', 'all'])],
            'status' => ['nullable', Rule::in(['pending', 'confirmed', 'completed', 'cancelled', 'no_show'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $scope = $data['scope'] ?? 'upcoming';
        $query = Appointment::query()
            ->with(['patient.user', 'doctor.specialty', 'doctor.facility', 'facility'])
            ->where('doctor_id', $doctor->id)
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status));

        if ($scope === 'today') {
            $query->whereBetween('starts_at', [now()->startOfDay(), now()->endOfDay()])->orderBy('starts_at');
        } elseif ($scope === 'upcoming') {
            $query->where('starts_at', '>=', now())->orderBy('starts_at');
        } elseif ($scope === 'past') {
            $query->where('starts_at', '<', now())->orderByDesc('starts_at');
        } else {
            $query->orderByDesc('starts_at');
        }

        $appointments = $query->paginate($data['per_page'] ?? 30)->withQueryString();

        return response()->json(ApiData::paginated($appointments, fn (Appointment $appointment) => ApiData::staffAppointment($appointment)));
    }

    public function createAppointment(Request $request)
    {
        $doctor = $this->doctorFor($request);
        $data = $request->validate([
            'patient_id' => ['required', 'integer', 'exists:patient_profiles,id'],
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'between:5,180'],
            'status' => ['nullable', Rule::in(['pending', 'confirmed'])],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $startsAt = Carbon::parse($data['starts_at']);
        $duration = (int) $data['duration_minutes'];

        $appointment = DB::transaction(function () use ($doctor, $data, $startsAt, $duration): Appointment {
            $lockedDoctor = Doctor::query()->whereKey($doctor->id)->lockForUpdate()->firstOrFail();
            $endsAt = AppointmentAvailability::assertAvailable($lockedDoctor, $startsAt, $duration);

            return Appointment::create([
                'patient_id' => $data['patient_id'],
                'doctor_id' => $lockedDoctor->id,
                'facility_id' => $lockedDoctor->facility_id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'duration_minutes' => $duration,
                'status' => $data['status'] ?? 'confirmed',
                'reason' => $data['reason'] ?? null,
            ]);
        });

        $appointment->load(['patient.user', 'doctor.specialty', 'doctor.facility', 'facility']);

        return response()->json(['data' => ApiData::staffAppointment($appointment)], 201);
    }

    public function availability(Request $request)
    {
        $doctor = $this->doctorFor($request);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'duration_minutes' => ['nullable', 'integer', 'between:5,180'],
            'appointment_id' => ['nullable', 'integer', 'exists:appointments,id'],
        ]);

        $exceptAppointmentId = $data['appointment_id'] ?? null;

        if ($exceptAppointmentId) {
            abort_unless(
                Appointment::whereKey($exceptAppointmentId)->where('doctor_id', $doctor->id)->exists(),
                404,
            );
        }

        $duration = (int) ($data['duration_minutes'] ?? 30);
        $date = Carbon::createFromFormat('Y-m-d', $data['date'], config('app.timezone'));
        $rules = $doctor->scheduleRules()->where('weekday', $date->dayOfWeek)->get();
        $dayStart = $date->copy()->startOfDay();
        $dayEnd = $date->copy()->endOfDay();
        $appointments = Appointment::where('doctor_id', $doctor->id)
            ->whereIn('status', ['pending', 'confirmed'])
            ->when($exceptAppointmentId, fn ($query) => $query->where('id', '<>', $exceptAppointmentId))
            ->where('starts_at', '<=', $dayEnd)
            ->where('ends_at', '>=', $dayStart)
            ->get();
        $timeOffs = $doctor->timeOffs()
            ->where('starts_at', '<=', $dayEnd)
            ->where('ends_at', '>=', $dayStart)
            ->get();
        $slots = collect();

        foreach ($rules as $rule) {
            $ruleStart = Carbon::parse($date->toDateString().' '.$rule->start_time, $date->getTimezone());
            $ruleEnd = Carbon::parse($date->toDateString().' '.$rule->end_time, $date->getTimezone());

            for ($slot = $ruleStart->copy(); $slot->copy()->addMinutes($duration)->lessThanOrEqualTo($ruleEnd); $slot->addMinutes($rule->slot_duration_minutes)) {
                $slotEnd = $slot->copy()->addMinutes($duration);
                $overlapsAppointment = $appointments->contains(fn ($appointment) => $appointment->starts_at->lt($slotEnd) && $appointment->ends_at->gt($slot));
                $overlapsTimeOff = $timeOffs->contains(fn ($timeOff) => $timeOff->starts_at->lt($slotEnd) && $timeOff->ends_at->gt($slot));

                if (! $overlapsAppointment && ! $overlapsTimeOff && $slot->isFuture()) {
                    $slots->push($slot->toIso8601String());
                }
            }
        }

        return response()->json(['data' => [
            'doctor_id' => $doctor->id,
            'date' => $date->toDateString(),
            'duration_minutes' => $duration,
            'appointment_id' => $exceptAppointmentId,
            'slots' => $slots->values(),
        ]]);
    }

    public function updateAppointmentStatus(Request $request, Appointment $appointment)
    {
        $doctor = $this->doctorFor($request);
        abort_unless($appointment->doctor_id === $doctor->id, 404);

        $data = $request->validate([
            'status' => ['required', Rule::in(['confirmed', 'completed', 'cancelled', 'no_show'])],
            'reason' => ['nullable', 'string', 'max:2000'],
            'session_notes' => ['nullable', 'string', 'max:6000'],
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'plan' => ['nullable', 'string', 'max:6000'],
        ]);

        DB::transaction(function () use ($appointment, $data): void {
            $payload = ['status' => $data['status']];

            if ($data['status'] === 'cancelled') {
                $payload['cancelled_at'] = now();
                $payload['cancellation_reason'] = $data['reason'] ?? null;
            }

            $appointment->update($payload);

            if ($data['status'] === 'completed' && (($data['session_notes'] ?? null) || ($data['diagnosis'] ?? null) || ($data['plan'] ?? null))) {
                MedicalRecord::create([
                    'patient_id' => $appointment->patient_id,
                    'doctor_id' => $appointment->doctor_id,
                    'facility_id' => $appointment->facility_id,
                    'recorded_at' => now(),
                    'type' => 'visit',
                    'title' => 'Visit session notes',
                    'diagnosis' => $data['diagnosis'] ?? null,
                    'notes' => trim(($data['session_notes'] ?? '')."\n\n".($data['plan'] ? 'Plan: '.$data['plan'] : '')) ?: null,
                ]);
            }
        });

        $appointment->load(['patient.user', 'doctor.specialty', 'doctor.facility', 'facility']);

        return response()->json(['data' => ApiData::staffAppointment($appointment)]);
    }

    public function rescheduleAppointment(Request $request, Appointment $appointment)
    {
        $doctor = $this->doctorFor($request);
        abort_unless($appointment->doctor_id === $doctor->id, 404);
        abort_if(in_array($appointment->status, ['completed', 'cancelled', 'no_show'], true), 422, 'This appointment cannot be rescheduled.');

        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'between:5,180'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $startsAt = Carbon::parse($data['starts_at']);
        $duration = isset($data['duration_minutes']) ? (int) $data['duration_minutes'] : $appointment->duration_minutes;

        DB::transaction(function () use ($appointment, $doctor, $data, $startsAt, $duration): void {
            $lockedAppointment = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $lockedDoctor = Doctor::query()->whereKey($doctor->id)->lockForUpdate()->firstOrFail();
            $endsAt = AppointmentAvailability::assertAvailable($lockedDoctor, $startsAt, $duration, $lockedAppointment->id);

            $lockedAppointment->update([
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'duration_minutes' => $duration,
                'reason' => $data['reason'] ?? $lockedAppointment->reason,
                'status' => 'confirmed',
                'cancelled_at' => null,
                'cancellation_reason' => null,
            ]);
        });

        $appointment->refresh()->load(['patient.user', 'doctor.specialty', 'doctor.facility', 'facility']);

        return response()->json(['data' => ApiData::staffAppointment($appointment)]);
    }

    public function patients(Request $request)
    {
        $doctor = $this->doctorFor($request);

        $patients = PatientProfile::query()
            ->with('user')
            ->whereHas('user', fn ($query) => $query->where('status', 'active'))
            ->whereHas('appointments', fn ($query) => $query->where('doctor_id', $doctor->id))
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn (PatientProfile $patient) => ApiData::patientSummary($patient))
            ->values();

        return response()->json(['data' => $patients]);
    }

    public function patient(Request $request, PatientProfile $patient)
    {
        $doctor = $this->doctorFor($request);
        $this->ensurePatientBelongsToDoctor($doctor, $patient);

        $patient->load('user', 'allergies');

        return response()->json(['data' => [
            'patient' => ApiData::patientSummary($patient),
            'allergies' => $patient->allergies->map(fn ($allergy) => [
                'id' => $allergy->id,
                'name' => $allergy->name,
                'reaction' => $allergy->pivot->reaction,
                'severity' => $allergy->pivot->severity,
            ])->values(),
            'appointments' => $patient->appointments()
                ->with(['doctor.specialty', 'doctor.facility', 'facility'])
                ->where('doctor_id', $doctor->id)
                ->orderByDesc('starts_at')
                ->limit(10)
                ->get()
                ->map(fn (Appointment $appointment) => ApiData::staffAppointment($appointment))
                ->values(),
            'records' => $patient->medicalRecords()
                ->with(['doctor.specialty', 'doctor.facility', 'facility'])
                ->where('doctor_id', $doctor->id)
                ->orderByDesc('recorded_at')
                ->limit(10)
                ->get()
                ->map(fn ($record) => ApiData::medicalRecord($record))
                ->values(),
            'vitals' => $patient->vitalMeasurements()
                ->orderByDesc('measured_at')
                ->limit(12)
                ->get()
                ->map(fn ($measurement) => ApiData::vital($measurement))
                ->values(),
        ]]);
    }

    public function createPatientRecord(Request $request, PatientProfile $patient)
    {
        $doctor = $this->doctorFor($request);
        $this->ensurePatientBelongsToDoctor($doctor, $patient);

        $data = $request->validate([
            'recorded_at' => ['nullable', 'date'],
            'type' => ['required', Rule::in(['visit', 'checkup', 'vaccine'])],
            'title' => ['required', 'string', 'max:255'],
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:6000'],
        ]);

        $record = MedicalRecord::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'facility_id' => $doctor->facility_id,
            'recorded_at' => isset($data['recorded_at']) ? Carbon::parse($data['recorded_at']) : now(),
            'type' => $data['type'],
            'title' => $data['title'],
            'diagnosis' => $data['diagnosis'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        $record->load(['doctor.specialty', 'doctor.facility', 'facility']);

        return response()->json(['data' => ApiData::medicalRecord($record)], 201);
    }

    public function updatePatientProfile(Request $request, PatientProfile $patient)
    {
        $doctor = $this->doctorFor($request);
        $this->ensurePatientBelongsToDoctor($doctor, $patient);

        $data = $request->validate([
            'blood_type' => ['nullable', Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'])],
        ]);

        $patient->update($data);
        $patient->load('user');

        return response()->json(['data' => ApiData::patientSummary($patient)]);
    }

    public function createPatientVital(Request $request, PatientProfile $patient)
    {
        $doctor = $this->doctorFor($request);
        $this->ensurePatientBelongsToDoctor($doctor, $patient);

        $data = $request->validate([
            'type' => ['required', 'string', 'max:100'],
            'value' => ['required', 'numeric'],
            'unit' => ['required', 'string', 'max:32'],
            'measured_at' => ['nullable', 'date'],
            'source' => ['nullable', 'string', 'max:255'],
        ]);

        $measurement = VitalMeasurement::create([
            'patient_id' => $patient->id,
            'type' => $data['type'],
            'value' => $data['value'],
            'unit' => $data['unit'],
            'measured_at' => isset($data['measured_at']) ? Carbon::parse($data['measured_at']) : now(),
            'source' => $data['source'] ?? 'doctor_dashboard',
        ]);

        return response()->json(['data' => ApiData::vital($measurement)], 201);
    }

    public function schedule(Request $request)
    {
        $doctor = $this->doctorFor($request);

        return response()->json(['data' => [
            'rules' => $doctor->scheduleRules()->orderBy('weekday')->orderBy('start_time')->get()->map(fn ($rule) => [
                'id' => $rule->id,
                'weekday' => $rule->weekday,
                'start_time' => $rule->start_time,
                'end_time' => $rule->end_time,
                'slot_duration_minutes' => $rule->slot_duration_minutes,
            ])->values(),
            'time_offs' => $doctor->timeOffs()->where('ends_at', '>=', now())->orderBy('starts_at')->get()->map(fn ($timeOff) => [
                'id' => $timeOff->id,
                'starts_at' => ApiData::date($timeOff->starts_at),
                'ends_at' => ApiData::date($timeOff->ends_at),
                'reason' => $timeOff->reason,
            ])->values(),
        ]]);
    }

    public function updateSchedule(Request $request)
    {
        $doctor = $this->doctorFor($request);
        $data = $request->validate([
            'rules' => ['required', 'array', 'min:1'],
            'rules.*.weekday' => ['required', 'integer', 'between:0,6'],
            'rules.*.start_time' => ['required', 'date_format:H:i'],
            'rules.*.end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'rules.*.slot_duration_minutes' => ['required', 'integer', 'between:5,180'],
        ]);

        DB::transaction(function () use ($doctor, $data): void {
            $doctor->scheduleRules()->delete();

            foreach ($data['rules'] as $rule) {
                DoctorScheduleRule::create([
                    'doctor_id' => $doctor->id,
                    'weekday' => $rule['weekday'],
                    'start_time' => $rule['start_time'],
                    'end_time' => $rule['end_time'],
                    'slot_duration_minutes' => $rule['slot_duration_minutes'],
                ]);
            }
        });

        return $this->schedule($request);
    }

    public function createTimeOff(Request $request)
    {
        $doctor = $this->doctorFor($request);
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        DoctorTimeOff::create([
            'doctor_id' => $doctor->id,
            'starts_at' => Carbon::parse($data['starts_at']),
            'ends_at' => Carbon::parse($data['ends_at']),
            'reason' => $data['reason'] ?? null,
        ]);

        return $this->schedule($request);
    }

    private function doctorFor(Request $request): Doctor
    {
        $doctor = $request->user()->doctor()->with(['specialty', 'facility'])->first();
        abort_unless($doctor, 403, 'No doctor profile is linked to this account.');

        return $doctor;
    }

    private function ensurePatientBelongsToDoctor(Doctor $doctor, PatientProfile $patient): void
    {
        abort_unless(
            Appointment::where('doctor_id', $doctor->id)->where('patient_id', $patient->id)->exists(),
            404,
        );
    }
}
