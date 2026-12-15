import { router, usePage } from "@inertiajs/react";
import { useState, useSyncExternalStore } from "react";
import Alert from "../components/Alert";
import Button from "../components/Button";
import {
    askPasskey,
    supportsPasskeys,
    type PasskeyLogin as PasskeyLoginUrls,
} from "../components/passkeys";
import { useTranslator } from "../components/useTranslator";

const neverChanges = () => () => {};

export default function PasskeyLogin() {
    const t = useTranslator();
    const { passkeyLogin, errors } = usePage<{
        passkeyLogin?: PasskeyLoginUrls | null;
    }>().props;
    // The server can't tell.
    const isSupported = useSyncExternalStore(
        neverChanges,
        supportsPasskeys,
        () => false,
    );
    const [isBusy, setIsBusy] = useState(false);
    const [hasFailed, setHasFailed] = useState(false);
    const error = hasFailed
        ? t("The passkey was not used. Try again, or log in another way.")
        : errors?.passkey;

    async function login({ optionsUrl, loginUrl }: PasskeyLoginUrls) {
        setIsBusy(true);
        setHasFailed(false);

        try {
            const credential = await askPasskey(optionsUrl);

            router.post(
                loginUrl,
                { credential },
                { onFinish: () => setIsBusy(false) },
            );
        } catch {
            setIsBusy(false);
            setHasFailed(true);
        }
    }

    if (!passkeyLogin || !isSupported) {
        return null;
    }

    return (
        <div className="space-y-3">
            {error && !isBusy ? <Alert variant="danger">{error}</Alert> : null}
            <Button
                variant="secondary"
                full
                processing={isBusy}
                onClick={() => void login(passkeyLogin)}
            >
                {t("Log in with a passkey")}
            </Button>
        </div>
    );
}
