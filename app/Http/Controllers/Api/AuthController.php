<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PatientProfile;
use App\Models\TermsAcceptance;
use App\Models\User;
use App\Support\ApiData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:32', 'unique:users,phone'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
            'accepted_terms' => ['accepted'],
            'terms_version' => ['nullable', 'string', 'max:64'],
        ]);

        $user = DB::transaction(function () use ($data, $request) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => Hash::make($data['password']),
                'role' => 'patient',
                'status' => 'active',
            ]);

            PatientProfile::create([
                'user_id' => $user->id,
                'patient_number' => 'P-'.now()->format('Y').'-'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT),
            ]);

            TermsAcceptance::create([
                'user_id' => $user->id,
                'terms_version' => $data['terms_version'] ?? 'v1',
                'accepted_at' => now(),
                'ip_address' => $request->ip(),
            ]);

            return $user;
        });

        return response()->json($this->authenticatedResponse($user), 201);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'login' => ['nullable', 'required_without:email', 'string'],
            'email' => ['nullable', 'required_without:login', 'string'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $login = $data['login'] ?? $data['email'];
        $user = User::query()
            ->where('email', $login)
            ->orWhere('phone', $login)
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'The provided credentials are incorrect.'], 422);
        }

        if (! $user->isPatient() || $user->status !== 'active') {
            abort(403, 'This account is not allowed to access the patient application.');
        }

        return response()->json($this->authenticatedResponse($user, $data['device_name'] ?? 'react-native'));
    }

    public function dashboardLogin(Request $request)
    {
        $data = $request->validate([
            'login' => ['nullable', 'required_without:email', 'string'],
            'email' => ['nullable', 'required_without:login', 'string'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $login = $data['login'] ?? $data['email'];
        $user = User::query()
            ->where('email', $login)
            ->orWhere('phone', $login)
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'The provided credentials are incorrect.'], 422);
        }

        if (! in_array($user->role, ['doctor', 'admin'], true) || $user->status !== 'active') {
            abort(403, 'This account is not allowed to access the dashboard.');
        }

        return response()->json($this->authenticatedResponse($user, $data['device_name'] ?? 'web-dashboard'));
    }

    public function dashboardMe(Request $request)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['doctor', 'admin'], true), 403);

        $user->load(['patientProfile.allergies', 'doctor.specialty', 'doctor.facility']);

        return response()->json(['data' => [
            'user' => ApiData::user($user),
            'profile' => $user->patientProfile ? ApiData::profile($user->patientProfile, true) : null,
            'doctor' => $user->doctor ? ApiData::doctor($user->doctor) : null,
        ]]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function forgotPassword(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);
        $status = Password::sendResetLink($request->only('email'));

        if ($status !== Password::RESET_LINK_SENT) {
            return response()->json(['message' => __($status)], 422);
        }

        return response()->json(['message' => __($status)]);
    }

    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::reset($data, function (User $user, string $password): void {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();

            $user->tokens()->delete();
        });

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['message' => __($status)], 422);
        }

        return response()->json(['message' => __($status)]);
    }

    private function authenticatedResponse(User $user, string $deviceName = 'react-native'): array
    {
        $user->load(['patientProfile.allergies', 'doctor.specialty', 'doctor.facility']);
        $abilities = match ($user->role) {
            'admin' => ['admin:api'],
            'doctor' => ['doctor:api'],
            default => ['patient:api'],
        };

        return [
            'token' => $user->createToken($deviceName, $abilities)->plainTextToken,
            'token_type' => 'Bearer',
            'data' => [
                'user' => ApiData::user($user),
                'profile' => $user->patientProfile ? ApiData::profile($user->patientProfile, true) : null,
                'doctor' => $user->doctor ? ApiData::doctor($user->doctor) : null,
            ],
        ];
    }
}
