<div>
    <x-guardian::slot place="passkeys.top" /><x-guardian::slot place="passkeys.before" />guardian test page: passkeys {{ $optionsUrl }}
    @foreach ($passkeys as $passkey) {{ $passkey['id'] }}:{{ $passkey['name'] }} @endforeach
    <x-guardian::slot place="passkeys.after" />
</div>
