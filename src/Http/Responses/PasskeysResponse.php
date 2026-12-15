<?php

namespace Datalogix\GuardianPasskeys\Http\Responses;

use Datalogix\Guardian\Support\Routing\Redirector;
use Datalogix\Guardian\Support\Status;
use Datalogix\GuardianPasskeys\PasskeysPlugin;
use Illuminate\Contracts\Support\Responsable;

class PasskeysResponse implements Responsable
{
    /**
     * @param  'added'|'renamed'|'removed'  $change
     */
    public function __construct(
        protected string $change,
        protected string $name,
    ) {}

    public function toResponse($request)
    {
        Status::flash(match ($this->change) {
            'added' => 'The passkey ":name" was added.',
            'renamed' => 'The passkey was renamed to ":name".',
            default => 'The passkey ":name" was deleted.',
        }, 'success', ['name' => $this->name]);

        return Redirector::redirect(PasskeysPlugin::get()->getPasskeysUrl());
    }
}
