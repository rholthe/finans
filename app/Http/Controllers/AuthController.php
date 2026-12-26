<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Feil passord per IP før sperre, og hvor lenge (sekunder). */
    private const MAKS_FORSOK = 10;

    private const SPERRE_SEKUNDER = 15 * 60;

    /**
     * Sjekk om gjeldende økt er innlogget.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'authenticated' => (bool) $request->session()->get('authenticated', false),
        ]);
    }

    /**
     * Logg inn med appens enkeltpassord. Setter en innlogget økt
     * som varer i ett år (se SESSION_LIFETIME i .env).
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        // Telles før passordet sjekkes, så samtidige forsøk ikke slipper forbi.
        $nokkel = 'login:'.$request->ip();
        if (RateLimiter::hit($nokkel, self::SPERRE_SEKUNDER) > self::MAKS_FORSOK) {
            $minutter = max(1, (int) ceil(RateLimiter::availableIn($nokkel) / 60));

            throw ValidationException::withMessages([
                'password' => ["For mange forsøk. Prøv igjen om {$minutter} min."],
            ])->status(429);
        }

        $hash = config('auth.app_password_hash');

        if (! $hash || ! Hash::check($validated['password'], $hash)) {
            throw ValidationException::withMessages([
                'password' => ['Feil passord.'],
            ]);
        }

        RateLimiter::clear($nokkel);
        $request->session()->regenerate();
        $request->session()->put('authenticated', true);

        return response()->json(['authenticated' => true]);
    }

    /**
     * Logg ut og forkast økten.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['authenticated' => false]);
    }
}
