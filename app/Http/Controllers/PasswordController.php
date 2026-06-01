<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class PasswordController extends Controller
{
    public function hash(Request $request)
    {
        $request->validate([
            'password' => 'required|string|min:8',
        ]);

        $hashed = Hash::make($request->password);

        return response()->json(['hashed_password' => $hashed], 200);
    }
}
