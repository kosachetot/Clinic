<?php

namespace App\Http\Controllers;

use App\Models\HrisUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $user = HrisUser::where('username', $request->username)
            ->where('status', 'active')
            ->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json(['message' => 'Invalid username or password'], 401);
        }

        if (! $user->canUseClinic()) {
            return response()->json(['message' => 'Your account does not have access to the Clinic system.'], 403);
        }

        $employee = $user->employee();

        $photoUrl = ($employee && ! empty($employee->picture_link))
            ? 'https://hrmis.doh12.com/storage/app/public/'.$employee->picture_link
            : null;

        return response()->json([
            'message' => 'Login successful',
            'token' => $user->createToken('clinic')->plainTextToken,
            'user' => [
                'id' => $user->id,
                'emp_id' => $user->emp_id,
                'username' => $user->username,
                'level' => $user->level,
                'full_name' => $user->fullName($employee),
                'position' => null, // TODO: kapag alam na ang table ng position
                'photo_url' => $photoUrl,
            ],
        ]);
    }

    // Deletes the token used for this request, so it can no longer be used
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out']);
    }
}
