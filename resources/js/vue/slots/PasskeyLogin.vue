<script setup lang="ts">
import { router, usePage } from "@inertiajs/vue3";
import { computed, onMounted, ref } from "vue";
import Alert from "../components/Alert.vue";
import Button from "../components/Button.vue";
import {
    askPasskey,
    supportsPasskeys,
    type PasskeyLogin,
} from "../components/passkeys";
import { useTranslator } from "../components/useTranslator";

const t = useTranslator();
const page = usePage<{ passkeyLogin?: PasskeyLogin | null }>();
const isSupported = ref(false);
const isBusy = ref(false);
const hasFailed = ref(false);
const error = computed(() =>
    hasFailed.value
        ? t("The passkey was not used. Try again, or log in another way.")
        : page.props.errors?.passkey,
);

// Not while rendering: the server can't tell.
onMounted(() => (isSupported.value = supportsPasskeys()));

async function login({ optionsUrl, loginUrl }: PasskeyLogin) {
    isBusy.value = true;
    hasFailed.value = false;

    try {
        const credential = await askPasskey(optionsUrl);

        router.post(
            loginUrl,
            { credential },
            { onFinish: () => (isBusy.value = false) },
        );
    } catch {
        isBusy.value = false;
        hasFailed.value = true;
    }
}
</script>

<template>
    <div v-if="page.props.passkeyLogin && isSupported" class="space-y-3">
        <Alert v-if="error && !isBusy" variant="danger">{{ error }}</Alert>
        <Button
            variant="secondary"
            full
            :processing="isBusy"
            @click="login(page.props.passkeyLogin)"
        >
            {{ t("Log in with a passkey") }}
        </Button>
    </div>
</template>
