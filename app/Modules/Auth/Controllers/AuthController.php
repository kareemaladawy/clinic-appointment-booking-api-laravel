<?php

namespace App\Modules\Auth\Controllers;

use App\Modules\Auth\Requests\LoginRequest;
use App\Modules\Auth\Requests\RefreshTokenRequest;
use App\Modules\Auth\Requests\RegisterRequest;
use App\Modules\Auth\Resources\TokenPairResource;
use App\Modules\Auth\Resources\UserResource;
use App\Modules\Auth\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response as EmptyResponse;
use Symfony\Component\HttpFoundation\Response;

final class AuthController
{
    public function __construct(private readonly AuthService $auth) {}

    /** Register a patient account. */
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = $this->auth->register($request->email(), $request->password());

        return (new UserResource($user))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    /** Log in and receive an access token and a refresh token. */
    public function login(LoginRequest $request): TokenPairResource
    {
        return new TokenPairResource($this->auth->login($request->email(), $request->password()));
    }

    /** Exchange a refresh token for a new pair; the used token is revoked. */
    public function refresh(RefreshTokenRequest $request): TokenPairResource
    {
        return new TokenPairResource($this->auth->refresh($request->refreshToken()));
    }

    /** Revoke a refresh token. Always 204. */
    public function logout(RefreshTokenRequest $request): EmptyResponse
    {
        $this->auth->logout($request->refreshToken());

        return new EmptyResponse(null, Response::HTTP_NO_CONTENT);
    }
}
