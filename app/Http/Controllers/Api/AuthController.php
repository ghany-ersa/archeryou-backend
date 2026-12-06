<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClubMembership;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const PHONE_TAKEN = 'Nomor sudah terdaftar, silakan masuk.';

    /** Self-registration: a login plus its athlete profile, with no club yet. */
    public function register(Request $request)
    {
        abort_unless(config('app.registration_enabled'), 403, 'Pendaftaran belum dibuka.');

        $request->merge(['phone' => Phone::normalize($request->input('phone')) ?? $request->input('phone')]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'birth_place' => ['required', 'string', 'max:255'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'after:1900-01-01', 'before_or_equal:today'],
            'gender' => ['required', Rule::in(['M', 'F'])],
            'phone' => ['required', 'string', 'regex:/^\+628\d{7,11}$/', 'unique:users,phone'],
            'password' => ['required', 'string', 'min:8', 'max:72'],
            'device_name' => ['required', 'string', 'max:255'],
        ], [
            'required' => 'Semua isian wajib diisi.',
            'birth_date.*' => 'Tanggal lahir tidak valid.',
            'gender.in' => 'Pilih gender.',
            'phone.regex' => 'Nomor telepon tidak valid. Contoh: 081234567890.',
            'phone.unique' => self::PHONE_TAKEN,
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.max' => 'Kata sandi maksimal 72 karakter.',
        ]);

        try {
            $user = DB::transaction(function () use ($data) {
                // Only these columns: `role` and `club_id` never come from the request.
                $user = User::create(Arr::only($data, ['name', 'phone', 'password']));
                $user->athlete()->create(Arr::only($data, ['name', 'gender', 'birth_place', 'birth_date']));

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Two requests for one number passed validation at the same time.
            throw ValidationException::withMessages(['phone' => self::PHONE_TAKEN]);
        }

        return response()->json($this->session($user->refresh(), $data['device_name']), 201);
    }

    /** By phone number, or by email for accounts an admin created. */
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required_without:phone', 'email'],
            'phone' => ['required_without:email', 'string'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        $field = isset($data['phone']) ? 'phone' : 'email';
        $value = $field === 'phone' ? Phone::normalize($data['phone']) : $data['email'];
        $user = $value === null ? null : User::where($field, $value)->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([$field => __('auth.failed')]);
        }

        return $this->session($user, $data['device_name']);
    }

    private function session(User $user, string $device): array
    {
        return [
            'token' => $user->createToken($device)->plainTextToken,
            ...$this->profile($user),
        ];
    }

    /** Lets the app refresh a cached profile: role, club and athlete link all change server-side. */
    public function me(Request $request)
    {
        return $this->profile($request->user());
    }

    /**
     * Delete the athlete's own account (AR-025). The database cascades from the athlete profile
     * to sessions, ends, arrows, attendance, memberships; personal plans go with the user. Score
     * audit rows and product events stay, without anyone's identity.
     */
    public function destroy(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasRole('athlete'), 403, 'Akun staf dihapus lewat admin.');
        $data = $request->validate(['password' => ['required', 'string']], ['password.required' => 'Masukkan kata sandi.']);
        if (! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => 'Kata sandi salah.']);
        }

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            // Explicitly: deleting the user alone only clears athletes.user_id.
            $user->athlete?->delete();
            $user->delete();
        });

        return response()->noContent();
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function profile(User $user): array
    {
        $athlete = $user->athlete;

        return [
            'user' => [...$user->only('id', 'name', 'email', 'phone', 'role', 'club_id'), 'club_name' => $user->club?->name],
            'athlete' => $athlete
                ? [
                    ...$athlete->only('id', 'name', 'club_id'),
                    'club_name' => $athlete->club?->name,
                    'club_logo_url' => $athlete->club?->logoUrl(),
                    'membership' => ClubMembership::stateFor($athlete),
                ]
                : null,
            // Pending join requests, for the badge on the coach's home screen.
            'club_requests' => $user->hasRole('coach', 'club_admin') && $user->club_id
                ? ClubMembership::open()->where('club_id', $user->club_id)->count()
                : null,
        ];
    }
}
