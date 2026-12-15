<?php

namespace Datalogix\GuardianPasskeys\Http\Controllers;

use Datalogix\Guardian\Support\Routing\Redirector;
use Datalogix\GuardianPasskeys\Actions\LoginWithPasskey;
use Datalogix\GuardianPasskeys\Actions\StartPasskeyLogin;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PasskeyLoginController
{
    public function options(): JsonResponse
    {
        // The challenge works once, in this session: a cached one would never be accepted.
        return response()->json(app(StartPasskeyLogin::class)())->header('Cache-Control', 'no-store');
    }

    /**
     * @return mixed
     */
    public function login(Request $request)
    {
        $credential = $request->input('credential');

        try {
            return app(LoginWithPasskey::class)(is_string($credential) ? $credential : '')
                ->toResponse(PasskeysPlugin::get()->getPasskeyLoginFeature()->getResponse());
        } catch (ValidationException $exception) {
            return Redirector::redirectToLogin()
                ->withErrors($exception->errors());
        }
    }
}
