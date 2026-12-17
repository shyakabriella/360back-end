<?php

namespace App\Modules\Authentication\Controllers;

use App\Http\Controllers\Controller;
use App\Models\LoginActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SessionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $current = $user->currentAccessToken()->id;

        $sessions = $user->tokens()
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->latest('id')
            ->paginate(20)
            ->through(fn ($token) => [
                'id' => $token->id,
                'device_name' => $token->name,
                'last_used_at' => $token->last_used_at,
                'expires_at' => $token->expires_at,
                'created_at' => $token->created_at,
                'current_device' => $token->id === $current,
            ]);

        return response()->json([
            'success' => true,
            'data' => $sessions,
        ]);
    }

    public function destroy(
        Request $request,
        string $id
    ): JsonResponse {
        DB::transaction(function () use ($request, $id) {
            $user = $request->user();

            $token = $user->tokens()
                ->whereKey($id)
                ->firstOrFail();

            $token->delete();

            LoginActivity::create([
                'user_id' => $user->id,
                'email' => $user->email,
                'event' => 'session_revoked',
                'device_name' => $token->name,
                'ip_address' => $request->ip(),
                'successful' => true,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Device session revoked.',
        ]);
    }

    public function others(Request $request): JsonResponse
    {
        $user = $request->user();
        DB::transaction(function () use ($user): void {
            $user->tokens()->whereKeyNot($user->currentAccessToken()->id)->delete();
            LoginActivity::create(['user_id' => $user->id, 'email' => $user->email, 'event' => 'other_sessions_revoked', 'successful' => true, 'ip_address' => request()->ip()]);
        });

        return response()->json(['success' => true]);
    }

    public function loginHistory(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => LoginActivity::query()->select(['id', 'created_at', 'device_name', 'event', 'successful'])
                ->when(in_array($request->query('result'), ['success', 'failed'], true), fn ($query) => $query->where('successful', $request->query('result') === 'success'))
                ->where('user_id', $request->user()->id)
                ->latest('id')
                ->paginate(20),
        ]);
    }
}
