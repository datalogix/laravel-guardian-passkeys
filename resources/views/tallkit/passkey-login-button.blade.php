@error('passkey')
    <div x-show="! isBusy && ! hasFailed">
        <tk:alert type="danger" :$message />
    </div>
@enderror

<template x-if="hasFailed">
    <div>
        <tk:alert type="danger" :message="__('The passkey was not used. Try again, or log in another way.')" />
    </div>
</template>

<tk:button
    type="submit"
    class="w-full"
    icon="key"
    :label="__('Log in with a passkey')"
    variant="outline"
    x-bind:disabled="isBusy"
/>
