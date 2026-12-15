@error('passkey')
    <x-guardian::alert variant="danger" x-show="! isBusy && ! hasFailed">{{ $message }}</x-guardian::alert>
@enderror

<template x-if="hasFailed">
    <x-guardian::alert variant="danger">
        {{ __('The passkey was not used. Try again, or log in another way.') }}
    </x-guardian::alert>
</template>

<x-guardian::button type="submit" variant="secondary" full x-bind:disabled="isBusy">
    {{ __('Log in with a passkey') }}
</x-guardian::button>
