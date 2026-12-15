<script setup lang="ts">
import { router, usePage } from "@inertiajs/vue3";
import { computed, onMounted, ref } from "vue";
import Alert from "./components/Alert.vue";
import AuthenticatedLayout from "./components/AuthenticatedLayout.vue";
import Button from "./components/Button.vue";
import {
    createPasskey,
    supportsPasskeys,
    type Passkey,
} from "./components/passkeys";
import { useTranslator } from "./components/useTranslator";

const props = defineProps<{
    passkeys: Passkey[];
    optionsUrl: string;
    status: string | null;
    statusType: string | null;
    endpoints: { register: string };
}>();

const t = useTranslator();
const page = usePage();
const isSupported = ref(false);
const isBusy = ref(false);
const hasFailed = ref(false);
const error = computed(() =>
    hasFailed.value
        ? t("The passkey was not created. Please try again.")
        : page.props.errors?.passkey,
);

// Not while rendering: the server can't tell.
onMounted(() => (isSupported.value = supportsPasskeys()));

const visit = {
    preserveScroll: true,
    onStart: () => {
        isBusy.value = true;
        hasFailed.value = false;
    },
    onFinish: () => (isBusy.value = false),
};

async function add() {
    isBusy.value = true;
    hasFailed.value = false;

    try {
        const created = await createPasskey(props.optionsUrl);

        if ("redirect" in created) {
            router.visit(created.redirect);

            return;
        }

        router.post(props.endpoints.register, created, visit);
    } catch {
        isBusy.value = false;
        hasFailed.value = true;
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
        window.confirm(t('Delete the passkey ":name"?', { name: passkey.name }))
    ) {
        router.delete(passkey.url, visit);
    }
}
</script>

<template>
    <AuthenticatedLayout
        :title="t('Passkeys')"
        :description="
            t(
                'Log in with the fingerprint, the face or the PIN of your device, or with a security key, instead of your password.',
            )
        "
        :status="status"
        :status-type="statusType"
        wide
    >
        <div class="space-y-4">
            <Alert v-if="error && !isBusy" variant="danger">{{ error }}</Alert>

            <ul
                v-if="passkeys.length > 0"
                class="divide-y divide-zinc-200 dark:divide-zinc-700"
            >
                <li
                    v-for="passkey in passkeys"
                    :key="passkey.id"
                    class="flex items-center justify-between gap-4 py-3 text-sm"
                >
                    <div>
                        <p class="font-medium text-zinc-900 dark:text-zinc-100">
                            {{ passkey.name }}
                        </p>
                        <p class="text-zinc-600 dark:text-zinc-400">
                            <template v-if="passkey.created">
                                <time :title="passkey.created.at">{{
                                    t("Added :time", {
                                        time: passkey.created.ago,
                                    })
                                }}</time>
                                ·
                            </template>
                            <time
                                v-if="passkey.lastUsed"
                                :title="passkey.lastUsed.at"
                                >{{
                                    t("Last used :time", {
                                        time: passkey.lastUsed.ago,
                                    })
                                }}</time
                            >
                            <template v-else>{{ t("Not used yet") }}</template>
                        </p>
                    </div>

                    <div class="flex shrink-0 gap-4">
                        <button
                            type="button"
                            :disabled="isBusy"
                            class="font-medium text-zinc-900 underline underline-offset-4 hover:no-underline disabled:opacity-60 dark:text-zinc-100"
                            @click="rename(passkey)"
                        >
                            {{ t("Rename") }}
                            <span class="sr-only">{{ passkey.name }}</span>
                        </button>
                        <button
                            type="button"
                            :disabled="isBusy"
                            class="text-red-600 underline underline-offset-4 hover:no-underline disabled:opacity-60 dark:text-red-400"
                            @click="remove(passkey)"
                        >
                            {{ t("Delete") }}
                            <span class="sr-only">{{ passkey.name }}</span>
                        </button>
                    </div>
                </li>
            </ul>
            <p v-else class="text-sm text-zinc-600 dark:text-zinc-400">
                {{ t("You have no passkeys yet.") }}
            </p>

            <Button v-if="isSupported" :processing="isBusy" @click="add">
                {{ t("Add a passkey") }}
            </Button>
            <p v-else class="text-sm text-zinc-600 dark:text-zinc-400">
                {{ t("This browser can't create passkeys.") }}
            </p>
        </div>
    </AuthenticatedLayout>
</template>
