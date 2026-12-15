<div class="space-y-6">
    <x-guardian::slot place="passkeys.top" />

    <tk:section
        :title="__('Passkeys')"
        :subtitle="__(
            'Log in with the fingerprint, the face or the PIN of your device, or with a security key, instead of your password.',
        )"
        :separator="false"
        title:level="1"
    >
        <tk:alert.session />
        <x-guardian::slot place="passkeys.before" />

        <x-guardian::passkeys-manager :options-url="$optionsUrl" class="space-y-4">
            @error('passkey')
                <tk:alert type="danger" :$message />
            @enderror

            <template x-if="hasFailed">
                <div>
                    <tk:alert type="danger" :message="__('The passkey was not created. Please try again.')" />
                </div>
            </template>

            @if (count($passkeys) > 0)
                <tk:item.group>
                    @foreach ($passkeys as $passkey)
                        @php($deleteConfirmation = __('Delete the passkey ":name"?', ['name' => $passkey['name']]))
                        <tk:item wire:key="passkey-{{ $passkey['id'] }}" :title="$passkey['name']">
                            <x-slot:description>
                                @if ($passkey['created'])
                                    <span title="{{ $passkey['created']['at'] }}">{{ __('Added :time', ['time' => $passkey['created']['ago']]) }}</span>
                                    ·
                                @endif
                                @if ($passkey['lastUsed'])
                                    <span title="{{ $passkey['lastUsed']['at'] }}">{{ __('Last used :time', ['time' => $passkey['lastUsed']['ago']]) }}</span>
                                @else
                                    {{ __('Not used yet') }}
                                @endif
                            </x-slot:description>

                            <x-slot:actions>
                                <tk:button
                                    :label="__('Rename')"
                                    :aria-label="__('Rename').' '.$passkey['name']"
                                    x-on:click="rename({{ Js::from($passkey['id']) }}, {{ Js::from($passkey['name']) }}, {{ Js::from(__('New name of the passkey')) }})"
                                />
                                <tk:button
                                    :label="__('Delete')"
                                    :aria-label="__('Delete').' '.$passkey['name']"
                                    :action="'remove('.Js::from($passkey['id']).')'"
                                    :confirm="$deleteConfirmation"
                                    variant="danger"
                                />
                            </x-slot:actions>
                        </tk:item>
                    @endforeach
                </tk:item.group>
            @else
                <tk:text variant="subtle" :label="__('You have no passkeys yet.')" />
            @endif

            <div x-show="! isSupported" x-cloak>
                <tk:text variant="subtle" :label="__('This browser can\'t create passkeys.')" />
            </div>

            <div x-show="isSupported">
                <tk:button icon="key" :label="__('Add a passkey')" x-on:click="add()" x-bind:disabled="isBusy" />
            </div>
        </x-guardian::passkeys-manager>
    </tk:section>

    <x-guardian::slot place="passkeys.after" />
</div>
