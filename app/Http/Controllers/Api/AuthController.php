<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Tenancy\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly TenantManager $tenants) {}

    /** POST /api/{tenant}/register — crea un cliente en ESTA tienda. */
    public function register(Request $request): JsonResponse
    {
        $tenantId = $this->tenants->id();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->where('tenant_id', $tenantId)],
            'password' => ['required', 'string', 'min:8'],
        ], ['email.unique' => 'Ese email ya está registrado en esta tienda.']);

        $user = new User($data);
        $user->tenant_id = $tenantId;
        $user->save();
        $user->assignRole(\App\Models\Role::CLIENTE);

        return response()->json([
            'token' => $user->issueTenantToken()->plainTextToken,
            'user' => $this->userPayload($user),
        ], 201);
    }

    /** POST /api/{tenant}/login — el email se busca SOLO dentro de la tienda de la URL. */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()
            ->where('tenant_id', $this->tenants->id())
            ->where('email', $data['email'])
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Credenciales incorrectas para esta tienda.']);
        }

        return response()->json([
            'token' => $user->issueTenantToken()->plainTextToken,
            'user' => $this->userPayload($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userPayload($request->user())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Sesión cerrada.']);
    }

    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->roleName(),
            'abilities' => $user->abilities(),
            'tenant' => $this->tenants->get()?->slug,
        ];
    }
}
