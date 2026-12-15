<x-guardian::card
    page="passkeys"
    :title="__('Passkeys')"
    :description="__('Log in with the fingerprint, the face or the PIN of your device, or with a security key, instead of your password.')"
    wide
>
    <x-guardian::passkeys-manager :options-url="$optionsUrl" class="space-y-4">
        @error('passkey')
            <x-guardian::alert variant="danger">{{ $message }}</x-guardian::alert>
        @enderror

        <template x-if="hasFailed">
            <x-guardian::alert variant="danger">{{ __('The passkey was not created. Please try again.') }}</x-guardian::alert>
        </template>

        @if (count($passkeys) > 0)
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($passkeys as $passkey)
                    <li
                        wire:key="passkey-{{ $passkey['id'] }}"
                        class="flex items-center justify-between gap-4 py-3 text-sm"
                    >
                        <div>
                            <p class="font-medium text-zinc-900 dark:text-zinc-100">{{ $passkey['name'] }}</p>
                            <p class="text-zinc-600 dark:text-zinc-400">
                                @if ($passkey['created'])
                                    <time title="{{ $passkey['created']['at'] }}">{{ __('Added :time', ['time' => $passkey['created']['ago']]) }}</time>
                                    ·
                                @endif
                                @if ($passkey['lastUsed'])
                                    <time title="{{ $passkey['lastUsed']['at'] }}">{{ __('Last used :time', ['time' => $passkey['lastUsed']['ago']]) }}</time>
                                @else
                                    {{ __('Not used yet') }}
                                @endif
                            </p>
                        </div>

                        <div class="flex shrink-0 gap-4">
                            <button
                                type="button"
                                x-on:click="rename({{ Js::from($passkey['id']) }}, {{ Js::from($passkey['name']) }}, {{ Js::from(__('New name of the passkey')) }})"
                                wire:loading.attr="disabled"
                                class="font-medium text-zinc-900 underline underline-offset-4 hover:no-underline disabled:opacity-60 dark:text-zinc-100"
                            >
                                {{ __('Rename') }}
                                <span class="sr-only">{{ $passkey['name'] }}</span>
                            </button>
                            <button
                                type="button"
                                wire:click="remove({{ Js::from($passkey['id']) }})"
                                wire:confirm="{{ __('Delete the passkey ":name"?', ['name' => $passkey['name']]) }}"
                                wire:loading.attr="disabled"
                                class="text-red-600 underline underline-offset-4 hover:no-underline disabled:opacity-60 dark:text-red-400"
                            >
                                {{ __('Delete') }}
                                <span class="sr-only">{{ $passkey['name'] }}</span>
                            </button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('You have no passkeys yet.') }}</p>
        @endif

        <p x-show="! isSupported" x-cloak class="text-sm text-zinc-600 dark:text-zinc-400">
            {{ __('This browser can\'t create passkeys.') }}
        </p>

        <x-guardian::button x-show="isSupported" x-on:click="add()" x-bind:disabled="isBusy">
            {{ __('Add a passkey') }}
        </x-guardian::button>
    </x-guardian::passkeys-manager>
</x-guardian::card>
