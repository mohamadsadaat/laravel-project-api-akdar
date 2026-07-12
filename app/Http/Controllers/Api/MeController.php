<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class MeController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user()->load('patientProfile.allergies');

        return response()->json(['data' => [
            'user' => ApiData::user($user),
            'profile' => ApiData::profile($user->patientProfile, true),
        ]]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone' => ['sometimes', 'string', 'max:32', Rule::unique('users')->ignore($user->id)],
            'birth_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before:today'],
            'gender' => ['sometimes', 'nullable', Rule::in(['male', 'female', 'other'])],
            'blood_type' => ['sometimes', 'nullable', 'string', 'max:8'],
            'height_cm' => ['sometimes', 'nullable', 'integer', 'between:30,300'],
            'weight_kg' => ['sometimes', 'nullable', 'numeric', 'between:1,1000'],
        ]);

        $user->fill(collect($data)->only(['name', 'email', 'phone'])->all())->save();
        $user->patientProfile()->update(collect($data)->only(['birth_date', 'gender', 'blood_type', 'height_cm', 'weight_kg'])->all());
        $user->load('patientProfile.allergies');

        return response()->json(['data' => [
            'user' => ApiData::user($user),
            'profile' => ApiData::profile($user->patientProfile, true),
        ]]);
    }

    public function avatar(Request $request)
    {
        $request->validate(['avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        $profile = $request->user()->patientProfile;

        if ($profile->avatar_path) {
            Storage::disk('public')->delete($profile->avatar_path);
        }

        $profile->update(['avatar_path' => $request->file('avatar')->store('avatars/'.$profile->patient_number, 'public')]);

        return response()->json(['data' => [
            'avatar_url' => ApiData::fileUrl($profile->avatar_path),
        ]]);
    }
}
