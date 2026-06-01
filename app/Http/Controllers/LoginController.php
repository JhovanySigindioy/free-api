<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class LoginController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->only('email', 'password');

        if (!$token = Auth::attempt($credentials)) {
            return response()->json(['message' => 'Credenciales inválidas'], 401);
        }

            $user = Auth::user();

            // Obtener oficinas asociadas al usuario
            $offices = DB::table('user_offices as uo')
                ->join('offices as o', 'uo.office_id', '=', 'o.id')
                ->where('uo.user_id', $user->id)
                ->select('o.id as office_id', 'o.name', 'o.representative_name', 'o.logo_url')
                ->get();

            return response()->json([
                'token' => $token,
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'offices' => $offices
            ]);
        }   

        public function me()
        {
            return response()->json(Auth::user());
        }

        public function logout()
        {
            Auth::logout();
            return response()->json(['message' => 'Sesión cerrada']);
        }
}
