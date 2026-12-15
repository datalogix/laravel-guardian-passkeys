<?php

namespace Datalogix\GuardianPasskeys\Http\Controllers;

use Datalogix\Guardian\Exceptions\PasswordConfirmationException;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianPasskeys\Actions\StartPasskeyRegistration;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;

class PasskeyRegistrationController
{
    /**
     * Fetched by the page: where to go instead, with a 409, when the password must be confirmed first.
     */
    public function options(): JsonResponse
    {
        /** @var Model&Authenticatable $user */
        $user = Guardian::user();

        try {
            $options = app(StartPasskeyRegistration::class)($user);
        } catch (PasswordConfirmationException) {
            Session::put('url.intended', PasskeysPlugin::get()->getPasskeysUrl());

            return response()->json(['redirect' => Guardian::getConfirmPasswordUrl()], 409);
        } catch (ValidationException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'errors' => $exception->errors()], 429);
        }

        return response()->json($options)->header('Cache-Control', 'no-store');
    }
}
