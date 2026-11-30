<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Symfony\Component\HttpFoundation\Response;

class RegisterResponse implements RegisterResponseContract
{
    public function toResponse($request): Response
    {
        if ($request->wantsJson()) {
            return new JsonResponse(['two_factor' => false], 201);
        }

        $invitationCode = $request->session()->pull('pending_team_invitation');
        if (is_string($invitationCode) && $invitationCode !== '') {
            return redirect()->route('invitations.show', $invitationCode);
        }

        return redirect()->intended(route('home'));
    }
}
