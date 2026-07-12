<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Support\ApiData;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DoctorController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'specialty_id' => ['nullable', 'integer', 'exists:specialties,id'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);

        $doctors = Doctor::query()->with(['specialty', 'facility'])->where('is_active', true)
            ->when($data['search'] ?? null, fn ($query, $search) => $query->where(function ($query) use ($search): void {
                $query->where('full_name', 'like', "%{$search}%")
                    ->orWhereHas('specialty', fn ($specialtyQuery) => $specialtyQuery->where('name_ar', 'like', "%{$search}%"));
            }))
            ->when($data['specialty_id'] ?? null, fn ($query, $specialtyId) => $query->where('specialty_id', $specialtyId))
            ->orderByDesc('rating_average')->orderBy('full_name')
            ->paginate($data['per_page'] ?? 15)->withQueryString();

        return response()->json(ApiData::paginated($doctors, fn (Doctor $doctor) => ApiData::doctor($doctor)));
    }

    public function show(Doctor $doctor)
    {
        abort_unless($doctor->is_active, 404);
        $doctor->load(['specialty', 'facility', 'scheduleRules']);

        return response()->json(['data' => array_merge(ApiData::doctor($doctor), [
            'schedule_rules' => $doctor->scheduleRules->map(fn ($rule) => [
                'weekday' => $rule->weekday,
                'start_time' => $rule->start_time,
                'end_time' => $rule->end_time,
                'slot_duration_minutes' => $rule->slot_duration_minutes,
            ])->values(),
        ])]);
    }

    public function availability(Request $request, Doctor $doctor)
    {
        abort_unless($doctor->is_active, 404);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'duration_minutes' => ['nullable', 'integer', 'between:5,180'],
        ]);
        $duration = (int) ($data['duration_minutes'] ?? 30);
        $date = Carbon::createFromFormat('Y-m-d', $data['date'], config('app.timezone'));
        $rules = $doctor->scheduleRules()->where('weekday', $date->dayOfWeek)->get();
        $dayStart = $date->copy()->startOfDay();
        $dayEnd = $date->copy()->endOfDay();
        $appointments = Appointment::where('doctor_id', $doctor->id)
            ->whereIn('status', ['pending', 'confirmed'])
            ->where('starts_at', '<=', $dayEnd)->where('ends_at', '>=', $dayStart)->get();
        $timeOffs = $doctor->timeOffs()->where('starts_at', '<=', $dayEnd)->where('ends_at', '>=', $dayStart)->get();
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
            'slots' => $slots->values(),
        ]]);
    }
}
