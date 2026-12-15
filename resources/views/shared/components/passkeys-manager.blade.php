{{--
    What the page of the passkeys does in the browser, around its list: `add()` creates a passkey with the options of
    `optionsUrl`, and `rename()` asks the new name. The view of each front-end puts the list and the buttons inside.
--}}
@props(['optionsUrl'])
<div
    data-options-url="{{ $optionsUrl }}"
    x-data="{
        isSupported: typeof window.PublicKeyCredential === 'function',
        isBusy: false,
        hasFailed: false,
        async add() {
            if (this.isBusy) {
                return;
            }

            this.isBusy = true;
            this.hasFailed = false;

            try {
                const response = await fetch(this.$root.dataset.optionsUrl, { headers: { Accept: 'application/json' } });
                const options = await response.json();

                if (response.status === 409) {
                    window.location.href = options.redirect;

                    return;
                }

                if (! response.ok) {
                    throw new Error(response.statusText);
                }

                const passkey = await navigator.credentials.create({
                    publicKey: {
                        ...options,
                        challenge: this.decode(options.challenge),
                        user: { ...options.user, id: this.decode(options.user.id) },
                        excludeCredentials: (options.excludeCredentials ?? []).map((credential) => ({
                            ...credential,
                            id: this.decode(credential.id),
                        })),
                    },
                });

                await this.$wire.register(
                    JSON.stringify({
                        id: passkey.id,
                        rawId: passkey.id,
                        type: passkey.type,
                        response: {
                            clientDataJSON: this.encode(passkey.response.clientDataJSON),
                            attestationObject: this.encode(passkey.response.attestationObject),
                        },
                    }),
                );
            } catch {
                this.hasFailed = true;
            } finally {
                this.isBusy = false;
            }
        },
        rename(id, name, question) {
            const newName = window.prompt(question, name);

            if (newName !== null && newName.trim() !== '' && newName !== name) {
                this.$wire.rename(id, newName);
            }
        },
        @include('guardian::passkeys-encoding')
    }"
    {{ $attributes }}
>
    {{ $slot }}
</div>
