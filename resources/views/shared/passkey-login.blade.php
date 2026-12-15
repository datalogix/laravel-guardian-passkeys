{{--
    The button to log in with a passkey, in the after slot of the login page. The form is posted once the browser gives
    the passkey, so what comes next (the home page, another step or an error) is a page like any other.
--}}
<form
    method="post"
    action="{{ $loginUrl }}"
    data-options-url="{{ $optionsUrl }}"
    class="space-y-3"
    x-data="{
        isSupported: typeof window.PublicKeyCredential === 'function',
        isBusy: false,
        hasFailed: false,
        async login() {
            if (this.isBusy) {
                return;
            }

            this.isBusy = true;
            this.hasFailed = false;

            try {
                this.$refs.credential.value = JSON.stringify(await this.askPasskey());
                this.$root.submit();
            } catch {
                this.isBusy = false;
                this.hasFailed = true;
            }
        },
        async askPasskey() {
            const response = await fetch(this.$root.dataset.optionsUrl, { headers: { Accept: 'application/json' } });

            if (! response.ok) {
                throw new Error(response.statusText);
            }

            const options = await response.json();
            const passkey = await navigator.credentials.get({
                publicKey: { ...options, challenge: this.decode(options.challenge), allowCredentials: [] },
            });

            return {
                id: passkey.id,
                rawId: passkey.id,
                type: passkey.type,
                response: {
                    clientDataJSON: this.encode(passkey.response.clientDataJSON),
                    authenticatorData: this.encode(passkey.response.authenticatorData),
                    signature: this.encode(passkey.response.signature),
                    userHandle: passkey.response.userHandle ? this.encode(passkey.response.userHandle) : null,
                },
            };
        },
        @include('guardian::passkeys-encoding')
    }"
    x-show="isSupported"
    x-on:submit.prevent="login()"
    x-on:pageshow.window="isBusy = false"
>
    @csrf
    <input type="hidden" name="credential" x-ref="credential" />
    @include('guardian::passkey-login-button')
</form>
