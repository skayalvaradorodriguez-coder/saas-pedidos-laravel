<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Tenancy\TenantManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Inicio de sesión web (guard "web", sesión) dentro de una tienda. */
class AuthController extends Controller
{
    public function __construct(private readonly TenantManager $tenants) {}

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // tenant_id forma parte de las credenciales: el mismo email en otra tienda no sirve aquí.
        $credentials = $data + ['tenant_id' => $this->tenants->id()];

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'Credenciales incorrectas para esta tienda.']);
        }

        $request->session()->regenerate();
        $default = $request->user()->isAdmin() ? route('admin.dashboard') : route('catalog');

        return redirect()->intended($default)->with('success', 'Bienvenido, '.$request->user()->name.'.');
    }

    public function showRegister(): View
    {
        return view('auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $tenantId = $this->tenants->id();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->where('tenant_id', $tenantId)],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], ['email.unique' => 'Ese email ya está registrado en esta tienda.']);

        $user = new User($data);
        $user->tenant_id = $tenantId;
        $user->save();
        $user->assignRole(\App\Models\Role::CLIENTE);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('catalog')->with('success', 'Cuenta creada. ¡Bienvenido!');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('catalog')->with('success', 'Sesión cerrada.');
    }
}
