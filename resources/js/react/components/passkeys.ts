export interface Passkey {
    id: number;
    name: string;
    created: HumanTime | null;
    lastUsed: HumanTime | null;
    url: string;
}

export interface HumanTime {
    ago: string;
    at: string;
}

export interface PasskeyLogin {
    optionsUrl: string;
    loginUrl: string;
}

interface RegistrationOptions {
    challenge: string;
    user: { id: string; name: string; displayName: string };
    excludeCredentials?: { id: string; type: "public-key" }[];
}

interface LoginOptions {
    challenge: string;
    rpId: string;
    timeout: number;
    userVerification: UserVerificationRequirement;
}

export function supportsPasskeys(): boolean {
    return typeof window.PublicKeyCredential === "function";
}

function decode(value: string): Uint8Array<ArrayBuffer> {
    return Uint8Array.from(
        atob(value.replaceAll("-", "+").replaceAll("_", "/")),
        (character) => character.charCodeAt(0),
    );
}

function encode(buffer: ArrayBuffer): string {
    return btoa(String.fromCharCode(...new Uint8Array(buffer)))
        .replaceAll("+", "-")
        .replaceAll("/", "_")
        .replaceAll("=", "");
}

/** Asks the browser for a passkey of this domain, and gives its answer as the JSON the server reads. */
export async function askPasskey(optionsUrl: string): Promise<string> {
    const response = await fetch(optionsUrl, {
        headers: { Accept: "application/json" },
    });

    if (!response.ok) {
        throw new Error(response.statusText);
    }

    const options: LoginOptions = await response.json();
    const passkey = (await navigator.credentials.get({
        publicKey: {
            ...options,
            challenge: decode(options.challenge),
            allowCredentials: [],
        },
    })) as PublicKeyCredential;
    const answer = passkey.response as AuthenticatorAssertionResponse;

    return JSON.stringify({
        id: passkey.id,
        rawId: passkey.id,
        type: passkey.type,
        response: {
            clientDataJSON: encode(answer.clientDataJSON),
            authenticatorData: encode(answer.authenticatorData),
            signature: encode(answer.signature),
            userHandle: answer.userHandle ? encode(answer.userHandle) : null,
        },
    });
}

/**
 * Creates a passkey with the options of the page, and gives the answer of the browser as the JSON the server reads, or
 * where to confirm the password first.
 */
export async function createPasskey(
    optionsUrl: string,
): Promise<{ credential: string } | { redirect: string }> {
    const response = await fetch(optionsUrl, {
        headers: { Accept: "application/json" },
    });
    const options = await response.json();

    if (response.status === 409) {
        return { redirect: options.redirect as string };
    }

    if (!response.ok) {
        throw new Error(response.statusText);
    }

    const creation = options as RegistrationOptions &
        Omit<PublicKeyCredentialCreationOptions, "challenge" | "user">;
    const passkey = (await navigator.credentials.create({
        publicKey: {
            ...creation,
            challenge: decode(creation.challenge),
            user: { ...creation.user, id: decode(creation.user.id) },
            excludeCredentials: (creation.excludeCredentials ?? []).map(
                (credential) => ({ ...credential, id: decode(credential.id) }),
            ),
        },
    })) as PublicKeyCredential;
    const answer = passkey.response as AuthenticatorAttestationResponse;

    return {
        credential: JSON.stringify({
            id: passkey.id,
            rawId: passkey.id,
            type: passkey.type,
            response: {
                clientDataJSON: encode(answer.clientDataJSON),
                attestationObject: encode(answer.attestationObject),
            },
        }),
    };
}
