<script setup>
import { computed, reactive, ref, watch } from "vue";
import { useRouter } from "vue-router";
import Icon from "./Icon.vue";
import Modal from "./Modal.vue";
import { locale, t } from "../i18n";
import { api, state, loadCommunity, useAction } from "../state";

const router = useRouter();
const register = computed(() => state.authMode === "register");
const form = reactive({ name: "", email: "", password: "", password_confirmation: "" });
const { busy, error, run } = useAction();
const errors = ref({});
error.value = state.authError;

const email = { key: "email", type: "email", autocomplete: "email", placeholder: "emailPlaceholder" };
const password = { key: "password", type: "password", autocomplete: "current-password" };
const fields = computed(() => register.value ? [
  { key: "name", autocomplete: "nickname", min: 2, max: 40, placeholder: "namePlaceholder" },
  email,
  { ...password, autocomplete: "new-password", min: 8, placeholder: "passwordPlaceholder" },
  { key: "password_confirmation", label: "passwordConfirmation", type: "password", autocomplete: "new-password", min: 8 },
] : [email, password]);

watch([register, locale], () => {
  errors.value = {};
  error.value = "";
});

function submit() {
  errors.value = {};
  run(async () => {
    await api("/sanctum/csrf-cookie");
    const data = await api(register.value ? "/api/register" : "/api/login", {
      method: "POST",
      body: JSON.stringify(register.value ? form : { email: form.email, password: form.password }),
    });
    state.user = data.user;
    state.authMode = null;
    await loadCommunity();
    if (router.currentRoute.value.path === "/") router.push("/account");
  }, e => { errors.value = e.fields || {}; });
}
</script>

<template>
  <Modal panel="auth-modal" :busy="busy" aria-labelledby="auth-title" @close="state.authMode = null">
    <div class="auth-mark"><Icon name="bolt" :size="27" /></div>
    <span class="eyebrow">{{ t("account") }}</span>
    <h2 id="auth-title">{{ t(register ? "registerTitle" : "loginTitle") }}</h2>
    <p class="muted">{{ t(register ? "registerSubtitle" : "loginSubtitle") }}</p>
    <a v-if="state.discordEnabled" class="button button-discord" href="/auth/discord/redirect">
      <Icon name="discord" />{{ t("continueDiscord") }}
    </a>
    <template v-else>
      <button class="button button-discord" disabled><Icon name="discord" />{{ t("continueDiscord") }}</button>
      <p class="discord-help">{{ t("discordUnavailable") }}</p>
    </template>
    <div class="form-divider"><span>{{ t("orEmail") }}</span></div>
    <form @submit.prevent="submit">
      <div v-if="error && !Object.keys(errors).length" class="error-message" role="alert">{{ error }}</div>
      <label v-for="(field, index) in fields" :key="field.key" class="form-field">
        {{ t(field.label || field.key) }}
        <input v-model="form[field.key]" :name="field.key" :type="field.type || 'text'" :autofocus="index === 0"
          :autocomplete="field.autocomplete" :minlength="field.min" :maxlength="field.max" required
          :placeholder="field.placeholder ? t(field.placeholder) : '••••••••'"
          :aria-invalid="!!errors[field.key]" />
        <span v-if="errors[field.key]" role="alert" class="field-error">{{ errors[field.key][0] }}</span>
      </label>
      <button class="button button-primary auth-submit" :disabled="busy">
        <span v-if="busy" class="spinner small"></span>
        {{ t(busy ? "submitting" : register ? "submitRegister" : "submitLogin") }}
        <Icon v-if="!busy" name="arrow" :size="18" />
      </button>
    </form>
    <p class="auth-switch">
      {{ t(register ? "haveAccount" : "noAccount") }}
      <button :disabled="busy" @click="state.authMode = register ? 'login' : 'register'">
        {{ t(register ? "login" : "register") }}
      </button>
    </p>
  </Modal>
</template>
