<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Support\ApiData;
use App\Support\AppointmentAvailability;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AppointmentController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'scope' => ['nullable', Rule::in(['upcoming', 'past'])],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);
        $scope = $data['scope'] ?? 'upcoming';
        $query = Appointment::query()->with(['doctor.specialty', 'doctor.facility', 'facility'])
            ->where('patient_id', $request->user()->patientProfile->id);

        if ($scope === 'upcoming') {
            $query->whereIn('status', ['pending', 'confirmed'])->where('starts_at', '>=', now())->orderBy('starts_at');
        } else {
            $query->where(function ($query): void {
                $query->where('starts_at', '<', now())->orWhereIn('status', ['completed', 'cancelled']);
            })->orderByDesc('starts_at');
        }

        $appointments = $query->paginate($data['per_page'] ?? 15)->withQueryString();

        return response()->json(ApiData::paginated($appointments, fn (Appointment $appointment) => ApiData::appointment($appointment)));
    }

    public function store(Request $request)
    {
        $data = $this->validateAppointmentInput($request);
        $data['duration_minutes'] = (int) $data['duration_minutes'];
        $startsAt = Carbon::parse($data['starts_at']);

        $appointment = DB::transaction(function () use ($request, $data, $startsAt) {
            // This row lock serializes availability checks for all slots of one doctor.
            $doctor = Doctor::query()->whereKey($data['doctor_id'])->lockForUpdate()->firstOrFail();
            $endsAt = AppointmentAvailability::assertAvailable($doctor, $startsAt, $data['duration_minutes']);

            return Appointment::create([
                'patient_id' => $request->user()->patientProfile->id,
                'doctor_id' => $doctor->id,
                'facility_id' => $doctor->facility_id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'duration_minutes' => $data['duration_minutes'],
                'status' => 'pending',
                'reason' => $data['reason'] ?? null,
            ]);
        });

        $appointment->load(['doctor.specialty', 'doctor.facility', 'facility']);

        return response()->json(['data' => ApiData::appointment($appointment)], 201);
    }

    public function cancel(Request $request, Appointment $appointment)
    {
        $this->ownedAppointment($request, $appointment);
        $data = $request->validate(['cancellation_reason' => ['nullable', 'string', 'max:1000']]);

        if (in_array($appointment->status, ['completed', 'cancelled'], true)) {
            return response()->json(['message' => 'This appointment cannot be cancelled.'], 422);
        }

        $appointment->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'cancellation_reason' => $data['cancellation_reason'] ?? null,
        ]);
        $appointment->load(['doctor.specialty', 'doctor.facility', 'facility']);

        return response()->json(['data' => ApiData::appointment($appointment)]);
    }

    public function reschedule(Request $request, Appointment $appointment)
    {
        $this->ownedAppointment($request, $appointment);

        if (in_array($appointment->status, ['completed', 'cancelled'], true)) {
            return response()->json(['message' => 'This appointment cannot be rescheduled.'], 422);
        }

        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'between:5,180'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $startsAt = Carbon::parse($data['starts_at']);
        $duration = isset($data['duration_minutes']) ? (int) $data['duration_minutes'] : $appointment->duration_minutes;

        $appointment = DB::transaction(function () use ($appointment, $data, $startsAt, $duration) {
            $lockedAppointment = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $doctor = Doctor::query()->whereKey($lockedAppointment->doctor_id)->lockForUpdate()->firstOrFail();
            $endsAt = AppointmentAvailability::assertAvailable($doctor, $startsAt, $duration, $lockedAppointment->id);

            $lockedAppointment->update([
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'duration_minutes' => $duration,
                'reason' => $data['reason'] ?? $lockedAppointment->reason,
                'status' => 'pending',
                'cancelled_at' => null,
                'cancellation_reason' => null,
            ]);

            return $lockedAppointment;
        });

        $appointment->load(['doctor.specialty', 'doctor.facility', 'facility']);

        return response()->json(['data' => ApiData::appointment($appointment)]);
    }

    private function validateAppointmentInput(Request $request): array
    {
        return $request->validate([
            'doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'between:5,180'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    private function ownedAppointment(Request $request, Appointment $appointment): void
    {
        abort_unless($appointment->patient_id === $request->user()->patientProfile->id, 404);
    }
}
