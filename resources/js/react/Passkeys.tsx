import { router, usePage } from "@inertiajs/react";
import { useState, useSyncExternalStore } from "react";
import Alert from "./components/Alert";
import AuthenticatedLayout from "./components/AuthenticatedLayout";
import Button from "./components/Button";
import {
    createPasskey,
    supportsPasskeys,
    type Passkey,
} from "./components/passkeys";
import { useTranslator } from "./components/useTranslator";

interface Props {
    passkeys: Passkey[];
    optionsUrl: string;
    status: string | null;
    statusType: string | null;
    endpoints: { register: string };
}

const neverChanges = () => () => {};

export default function Passkeys({
    passkeys,
    optionsUrl,
    status,
    statusType,
    endpoints,
}: Props) {
    const t = useTranslator();
    const { errors } = usePage().props;
    // The server can't tell.
    const isSupported = useSyncExternalStore(
        neverChanges,
        supportsPasskeys,
        () => false,
    );
    const [isBusy, setIsBusy] = useState(false);
    const [hasFailed, setHasFailed] = useState(false);
    const error = hasFailed
        ? t("The passkey was not created. Please try again.")
        : errors?.passkey;

    const visit = {
        preserveScroll: true,
        onStart: () => {
            setIsBusy(true);
            setHasFailed(false);
        },
        onFinish: () => setIsBusy(false),
    };

    async function add() {
        setIsBusy(true);
        setHasFailed(false);

        try {
            const created = await createPasskey(optionsUrl);

            if ("redirect" in created) {
                router.visit(created.redirect);

                return;
            }

            router.post(endpoints.register, created, visit);
        } catch {
            setIsBusy(false);
            setHasFailed(true);
        }
    }

    function rename(passkey: Passkey) {
        const name = window.prompt(t("New name of the passkey"), passkey.name);

        if (name !== null && name.trim() !== "" && name !== passkey.name) {
            router.patch(passkey.url, { name }, visit);
        }
    }

    function remove(passkey: Passkey) {
        if (
            window.confirm(
                t('Delete the passkey ":name"?', { name: passkey.name }),
            )
        ) {
            router.delete(passkey.url, visit);
        }
    }

    return (
        <AuthenticatedLayout
            title={t("Passkeys")}
            description={t(
                "Log in with the fingerprint, the face or the PIN of your device, or with a security key, instead of your password.",
            )}
            status={status}
            statusType={statusType}
            wide
        >
            <div className="space-y-4">
                {error && !isBusy ? (
                    <Alert variant="danger">{error}</Alert>
                ) : null}

                {passkeys.length > 0 ? (
                    <ul className="divide-y divide-zinc-200 dark:divide-zinc-700">
                        {passkeys.map((passkey) => (
                            <li
                                key={passkey.id}
                                className="flex items-center justify-between gap-4 py-3 text-sm"
                            >
                                <div>
                                    <p className="font-medium text-zinc-900 dark:text-zinc-100">
                                        {passkey.name}
                                    </p>
                                    <p className="text-zinc-600 dark:text-zinc-400">
                                        {passkey.created ? (
                                            <>
                                                <time
                                                    title={passkey.created.at}
                                                >
                                                    {t("Added :time", {
                                                        time: passkey.created
                                                            .ago,
                                                    })}
                                                </time>{" "}
                                                ·{" "}
                                            </>
                                        ) : null}
                                        {passkey.lastUsed ? (
                                            <time title={passkey.lastUsed.at}>
                                                {t("Last used :time", {
                                                    time: passkey.lastUsed.ago,
                                                })}
                                            </time>
                                        ) : (
                                            t("Not used yet")
                                        )}
                                    </p>
                                </div>

                                <div className="flex shrink-0 gap-4">
                                    <button
                                        type="button"
                                        disabled={isBusy}
                                        className="font-medium text-zinc-900 underline underline-offset-4 hover:no-underline disabled:opacity-60 dark:text-zinc-100"
                                        onClick={() => rename(passkey)}
                                    >
                                        {t("Rename")}
                                        <span className="sr-only">
                                            {passkey.name}
                                        </span>
                                    </button>
                                    <button
                                        type="button"
                                        disabled={isBusy}
                                        className="text-red-600 underline underline-offset-4 hover:no-underline disabled:opacity-60 dark:text-red-400"
                                        onClick={() => remove(passkey)}
                                    >
                                        {t("Delete")}
                                        <span className="sr-only">
                                            {passkey.name}
                                        </span>
                                    </button>
                                </div>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="text-sm text-zinc-600 dark:text-zinc-400">
                        {t("You have no passkeys yet.")}
                    </p>
                )}

                {isSupported ? (
                    <Button processing={isBusy} onClick={() => void add()}>
                        {t("Add a passkey")}
                    </Button>
                ) : (
                    <p className="text-sm text-zinc-600 dark:text-zinc-400">
                        {t("This browser can't create passkeys.")}
                    </p>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
