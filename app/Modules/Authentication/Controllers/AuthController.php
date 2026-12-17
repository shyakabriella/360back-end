<?php

namespace App\Modules\Authentication\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Authentication\Requests\LoginRequest;
use App\Modules\Authentication\Resources\AuthenticatedUserResource;
use App\Modules\Authentication\Services\AuthenticationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private AuthenticationService $authentication
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authentication->login(
            $request->validated(),
            $request
        );

        return response()->json([
            'success' => true,
            'message' => 'Login successful.',
            'data' => [
                'user' => new AuthenticatedUserResource(
                    $result['user']
                ),
                'access_token' => $result['token'],
                'token_type' => 'Bearer',
                'expires_at' => $result['expires_at'],
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => new AuthenticatedUserResource(
                $request->user()
            ),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authentication->logout($request);

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $this->authentication->logoutAll($request);

        return response()->json([
            'success' => true,
            'message' => 'All devices logged out successfully.',
        ]);
    }
}
