<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\VitalMeasurement;
use App\Support\ApiData;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user()->load('patientProfile');
        $patientId = $user->patientProfile->id;
        $upcoming = Appointment::with(['doctor.specialty', 'doctor.facility', 'facility'])
            ->where('patient_id', $patientId)
            ->whereIn('status', ['pending', 'confirmed'])
            ->where('starts_at', '>=', now())
            ->orderBy('starts_at')
            ->first();

        $latestVital = fn (string $type) => VitalMeasurement::where('patient_id', $patientId)
            ->where('type', $type)->latest('measured_at')->value('value');

        return response()->json(['data' => [
            'user' => ApiData::user($user),
            'upcoming_appointment' => $upcoming ? ApiData::appointment($upcoming) : null,
            'activity_summary' => [
                'steps' => ($value = $latestVital('steps')) === null ? null : (float) $value,
                'heart_rate' => ($value = $latestVital('heart_rate')) === null ? null : (float) $value,
            ],
            'recent_notifications' => $user->notifications()->latest()->limit(5)->get()->map(fn ($notification) => [
                'id' => $notification->id,
                'type' => $notification->type,
                'data' => $notification->data,
                'read_at' => ApiData::date($notification->read_at),
                'created_at' => ApiData::date($notification->created_at),
            ])->values(),
        ]]);
    }
}
