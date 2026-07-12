<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\Doctor;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class AppointmentAvailability
{
    public static function assertAvailable(Doctor $doctor, Carbon $startsAt, int $durationMinutes, ?int $exceptAppointmentId = null): Carbon
    {
        if (! $doctor->is_active) {
            throw ValidationException::withMessages(['doctor_id' => 'The selected doctor is unavailable.']);
        }

        if ($startsAt->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages(['starts_at' => 'The appointment must be in the future.']);
        }

        $endsAt = $startsAt->copy()->addMinutes($durationMinutes);

        if (! $startsAt->isSameDay($endsAt)) {
            throw ValidationException::withMessages(['starts_at' => 'The appointment must start and end on the same day.']);
        }

        $rule = $doctor->scheduleRules()
            ->where('weekday', $startsAt->dayOfWeek)
            ->get()
            ->first(function ($schedule) use ($startsAt, $endsAt) {
                $ruleStart = Carbon::parse($startsAt->toDateString().' '.$schedule->start_time, $startsAt->getTimezone());
                $ruleEnd = Carbon::parse($startsAt->toDateString().' '.$schedule->end_time, $startsAt->getTimezone());

                return $startsAt->greaterThanOrEqualTo($ruleStart) && $endsAt->lessThanOrEqualTo($ruleEnd)
                    && $ruleStart->diffInMinutes($startsAt) % $schedule->slot_duration_minutes === 0;
            });

        if (! $rule) {
            throw ValidationException::withMessages(['starts_at' => 'The selected time is outside the doctor schedule.']);
        }

        $onTimeOff = $doctor->timeOffs()
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->exists();

        if ($onTimeOff) {
            throw ValidationException::withMessages(['starts_at' => 'The doctor is unavailable at the selected time.']);
        }

        $conflict = Appointment::query()
            ->where('doctor_id', $doctor->id)
            ->whereIn('status', ['pending', 'confirmed'])
            ->when($exceptAppointmentId, fn ($query) => $query->where('id', '<>', $exceptAppointmentId))
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->lockForUpdate()
            ->exists();

        if ($conflict) {
            throw ValidationException::withMessages(['starts_at' => 'This time slot has just been booked. Please choose another time.']);
        }

        return $endsAt;
    }
}
