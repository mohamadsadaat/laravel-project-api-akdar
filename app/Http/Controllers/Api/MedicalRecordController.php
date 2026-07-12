<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MedicalRecord;
use App\Models\RecordAttachment;
use App\Support\ApiData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MedicalRecordController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['per_page' => ['nullable', 'integer', 'between:1,50']]);
        $records = MedicalRecord::query()->with(['doctor.specialty', 'doctor.facility', 'facility'])
            ->where('patient_id', $request->user()->patientProfile->id)
            ->latest('recorded_at')->paginate($data['per_page'] ?? 15)->withQueryString();

        return response()->json(ApiData::paginated($records, fn (MedicalRecord $record) => ApiData::medicalRecord($record)));
    }

    public function show(Request $request, MedicalRecord $record)
    {
        $this->ownedRecord($request, $record);
        $record->load(['doctor.specialty', 'doctor.facility', 'facility', 'attachments']);

        return response()->json(['data' => ApiData::medicalRecord($record, true)]);
    }

    public function prescription(Request $request, MedicalRecord $record)
    {
        $this->ownedRecord($request, $record);
        $prescription = $record->prescriptions()->with(['doctor.specialty', 'doctor.facility', 'items'])->latest('issued_at')->firstOrFail();

        return response()->json(['data' => ApiData::prescription($prescription)]);
    }

    public function download(Request $request, RecordAttachment $attachment)
    {
        $attachment->load('medicalRecord');
        $this->ownedRecord($request, $attachment->medicalRecord);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
        ]);
    }

    private function ownedRecord(Request $request, MedicalRecord $record): void
    {
        abort_unless($record->patient_id === $request->user()->patientProfile->id, 404);
    }
}
