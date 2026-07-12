<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\MedicalRecord;
use App\Models\PatientProfile;
use App\Models\Prescription;
use App\Models\RecordAttachment;
use App\Models\User;
use App\Models\VitalMeasurement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ApiData
{
    public static function fileUrl(?string $path, string $disk = 'public'): ?string
    {
        return $path ? url(Storage::disk($disk)->url($path)) : null;
    }

    public static function date($value): ?string
    {
        return $value?->toIso8601String();
    }

    public static function user(User $user): array
    {
        $profile = $user->relationLoaded('patientProfile') ? $user->patientProfile : null;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'status' => $user->status,
            'avatar_url' => self::fileUrl($profile?->avatar_path),
        ];
    }

    public static function profile(PatientProfile $profile, bool $withAllergies = false): array
    {
        $data = [
            'id' => $profile->id,
            'patient_number' => $profile->patient_number,
            'avatar_url' => self::fileUrl($profile->avatar_path),
            'birth_date' => $profile->birth_date?->toDateString(),
            'gender' => $profile->gender,
            'blood_type' => $profile->blood_type,
            'height_cm' => $profile->height_cm,
            'weight_kg' => $profile->weight_kg === null ? null : (float) $profile->weight_kg,
        ];

        if ($withAllergies) {
            $data['allergies'] = $profile->allergies->map(fn ($allergy) => [
                'id' => $allergy->id,
                'name' => $allergy->name,
                'reaction' => $allergy->pivot->reaction,
                'severity' => $allergy->pivot->severity,
                'notes' => $allergy->pivot->notes,
            ])->values();
        }

        return $data;
    }

    public static function patientSummary(PatientProfile $profile): array
    {
        $user = $profile->relationLoaded('user') ? $profile->user : null;

        return [
            'id' => $profile->id,
            'patient_number' => $profile->patient_number,
            'name' => $user?->name,
            'email' => $user?->email,
            'phone' => $user?->phone,
            'avatar_url' => self::fileUrl($profile->avatar_path),
            'birth_date' => $profile->birth_date?->toDateString(),
            'gender' => $profile->gender,
            'blood_type' => $profile->blood_type,
            'height_cm' => $profile->height_cm,
            'weight_kg' => $profile->weight_kg === null ? null : (float) $profile->weight_kg,
        ];
    }

    public static function doctor(Doctor $doctor): array
    {
        return [
            'id' => $doctor->id,
            'name' => $doctor->full_name,
            'full_name' => $doctor->full_name,
            'avatar_url' => self::fileUrl($doctor->avatar_path),
            'bio' => $doctor->bio,
            'rating_average' => (float) $doctor->rating_average,
            'reviews_count' => $doctor->reviews_count,
            'is_active' => $doctor->is_active,
            'specialty' => $doctor->specialty ? [
                'id' => $doctor->specialty->id,
                'name_ar' => $doctor->specialty->name_ar,
            ] : null,
            'facility' => $doctor->facility ? [
                'id' => $doctor->facility->id,
                'name' => $doctor->facility->name,
                'type' => $doctor->facility->type,
                'address' => $doctor->facility->address,
                'phone' => $doctor->facility->phone,
                'location' => $doctor->facility->location,
            ] : null,
        ];
    }

    public static function appointment(Appointment $appointment): array
    {
        return [
            'id' => $appointment->id,
            'doctor' => $appointment->doctor ? self::doctor($appointment->doctor) : null,
            'facility' => $appointment->facility ? [
                'id' => $appointment->facility->id,
                'name' => $appointment->facility->name,
                'type' => $appointment->facility->type,
                'address' => $appointment->facility->address,
            ] : null,
            'starts_at' => self::date($appointment->starts_at),
            'ends_at' => self::date($appointment->ends_at),
            'duration_minutes' => $appointment->duration_minutes,
            'status' => $appointment->status,
            'reason' => $appointment->reason,
            'cancelled_at' => self::date($appointment->cancelled_at),
            'cancellation_reason' => $appointment->cancellation_reason,
        ];
    }

    public static function staffAppointment(Appointment $appointment): array
    {
        return array_merge(self::appointment($appointment), [
            'patient' => $appointment->patient ? self::patientSummary($appointment->patient) : null,
        ]);
    }

    public static function medicalRecord(MedicalRecord $record, bool $detailed = false): array
    {
        $data = [
            'id' => $record->id,
            'recorded_at' => self::date($record->recorded_at),
            'type' => $record->type,
            'title' => $record->title,
            'diagnosis' => $record->diagnosis,
            'notes' => $record->notes,
            'doctor' => $record->doctor ? self::doctor($record->doctor) : null,
            'facility' => $record->facility ? ['id' => $record->facility->id, 'name' => $record->facility->name] : null,
        ];

        if ($detailed) {
            $data['attachments'] = $record->attachments->map(fn (RecordAttachment $attachment) => [
                'id' => $attachment->id,
                'original_name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'size' => $attachment->size,
                'download_url' => route('api.v1.attachments.download', $attachment),
            ])->values();
        }

        return $data;
    }

    public static function prescription(Prescription $prescription): array
    {
        return [
            'id' => $prescription->id,
            'issued_at' => self::date($prescription->issued_at),
            'notes' => $prescription->notes,
            'doctor' => $prescription->doctor ? self::doctor($prescription->doctor) : null,
            'items' => $prescription->items->map(fn ($item) => [
                'id' => $item->id,
                'medicine_name' => $item->medicine_name,
                'dose' => $item->dose,
                'frequency' => $item->frequency,
                'duration' => $item->duration,
                'instructions' => $item->instructions,
            ])->values(),
        ];
    }

    public static function vital(VitalMeasurement $measurement): array
    {
        return [
            'id' => $measurement->id,
            'type' => $measurement->type,
            'value' => (float) $measurement->value,
            'unit' => $measurement->unit,
            'measured_at' => self::date($measurement->measured_at),
            'source' => $measurement->source,
        ];
    }

    public static function paginated(LengthAwarePaginator $paginator, callable $transform): array
    {
        return [
            'data' => collect($paginator->items())->map($transform)->values(),
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'from' => $paginator->firstItem(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ],
        ];
    }
}
