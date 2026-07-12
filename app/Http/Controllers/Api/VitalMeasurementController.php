<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\VitalMeasurement;
use App\Support\ApiData;
use Illuminate\Http\Request;

class VitalMeasurementController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'type' => ['nullable', 'string', 'max:50'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);
        $measurements = VitalMeasurement::query()
            ->where('patient_id', $request->user()->patientProfile->id)
            ->when($data['from'] ?? null, fn ($query, $from) => $query->where('measured_at', '>=', $from))
            ->when($data['to'] ?? null, fn ($query, $to) => $query->where('measured_at', '<=', $to))
            ->when($data['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->latest('measured_at')->paginate($data['per_page'] ?? 30)->withQueryString();

        return response()->json(ApiData::paginated($measurements, fn (VitalMeasurement $measurement) => ApiData::vital($measurement)));
    }
}
