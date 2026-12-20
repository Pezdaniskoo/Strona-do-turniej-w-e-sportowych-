<script setup>
import { nextTick, reactive, ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import Icon from "../components/Icon.vue";
import { t } from "../i18n";
import { gameById, mutate, openAuth, state, useAction } from "../state";
import "../tournament.css";

const router = useRouter();
const route = useRoute();
const { busy, error, run } = useAction();
const errors = ref({});
const editor = ref(null);
const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
const dates = {
  registration_starts_at: "eventOpens",
  registration_ends_at: "registrationUntil",
  starts_at: "eventStart",
};
const points = {
  win_points: "eventWin",
  draw_points: "eventDraw",
  loss_points: "eventLoss",
};

// The UTC offset can change between registration and kickoff.
function localDate(hours) {
  const value = new Date(Date.now() + hours * 3600000);
  return new Date(value.getTime() - value.getTimezoneOffset() * 60000)
    .toISOString().slice(0, 16);
}
const basePoints = { win_points: 3, draw_points: 1, loss_points: 0 };
const form = reactive({
  name: "",
  game_id: gameById(route.query.game)?.id || state.catalog.games[0]?.id,
  format: route.query.format === "league" ? "league" : "cup",
  description: "",
  prize: "",
  registration_starts_at: localDate(0),
  registration_ends_at: localDate(168),
  starts_at: localDate(169),
  min_teams: 2,
  max_teams: 8,
  ...basePoints,
});

function validate(open, close, start) {
  const fields = {};
  if (form.name.trim().length < 2) fields.name = t("eventNameLength");
  if (form.min_teams > form.max_teams) fields.max_teams = t("eventLimitsError");
  if (form.format === "league" && (form.win_points < form.draw_points || form.draw_points < form.loss_points)) {
    fields.draw_points = t("eventPointsError");
  }
  if (!(close > open && close > Date.now())) {
    fields.registration_ends_at = t("eventCloseError");
  }
  if (!(start >= close)) fields.starts_at = t("eventStartError");
  return fields;
}

async function submit() {
  const open = new Date(form.registration_starts_at);
  const close = new Date(form.registration_ends_at);
  const start = new Date(form.starts_at);
  errors.value = validate(open, close, start);
  await run(async () => {
    if (Object.keys(errors.value).length) return;
    const { id } = await mutate("/api/competitions", {
      ...form,
      ...(form.format === "cup" ? basePoints : {}),
      registration_starts_at: open.toISOString(),
      registration_ends_at: close.toISOString(),
      starts_at: start.toISOString(),
    });
    await router.push(`/competitions/${id}`);
  }, (issue) => {
    for (const [field, messages] of Object.entries(issue.fields || {})) {
      errors.value[field] = messages[0];
    }
  });
  await nextTick();
  const invalid = editor.value?.querySelector('[aria-invalid="true"]');
  if (invalid) {
    error.value = "";
    invalid.focus();
  }
}
</script>

<template>
  <RouterLink class="back-link" :to="{ path: '/competitions', query: route.query }">
    <Icon name="arrow" :size="17" />{{ t("back") }}
  </RouterLink>
  <div class="page-heading">
    <div>
      <span class="eyebrow">{{ t("eventOrganizer") }}</span>
      <h1>{{ t("eventCreate") }}</h1>
    </div>
    <span class="page-heading-icon"><Icon name="trophy" :size="34" /></span>
  </div>
  <section v-if="!state.user" class="panel guest-account">
    <h2>{{ t("eventSignIn") }}</h2>
    <div class="guest-actions">
      <button class="button button-primary" @click="openAuth()">{{ t("login") }}</button>
      <button class="button button-secondary" @click="openAuth('register')">{{ t("register") }}</button>
    </div>
  </section>
  <form v-else ref="editor" class="event-editor" @submit.prevent="submit">
    <section class="panel about-panel">
      <h2>{{ t("aboutCompetition") }}</h2>
      <label class="form-field">
        {{ t("eventName") }}
        <input v-model.trim="form.name" name="name" required minlength="2" maxlength="100" :aria-invalid="!!errors.name" />
        <span v-if="errors.name" class="field-error" role="alert">{{ errors.name }}</span>
      </label>
      <label class="form-field">
        {{ t("eventGame") }}
        <select v-model="form.game_id" name="game_id" required :aria-invalid="!!errors.game_id">
          <option v-for="game in state.catalog.games" :key="game.id" :value="game.id">{{ game.name }}</option>
        </select>
        <span v-if="errors.game_id" class="field-error">{{ errors.game_id }}</span>
      </label>
      <fieldset class="event-formats">
        <legend>{{ t("format") }}</legend>
        <div class="event-pair">
          <label v-for="type in ['cup', 'league']" :key="type" :class="{ selected: form.format === type }">
            <input v-model="form.format" type="radio" name="format" :value="type" />
            <strong>{{ t(type) }}</strong>
            <small>{{ t(type === 'league' ? 'eventLeague' : 'eventCup') }}</small>
          </label>
        </div>
      </fieldset>
      <div v-if="form.format === 'league'" class="event-pair">
        <label v-for="(label, field) in points" :key="field" class="form-field">
          {{ t(label) }}
          <input v-model.number="form[field]" :name="field" type="number" inputmode="numeric" min="0" max="100" required :aria-invalid="!!errors[field]" />
          <span v-if="errors[field]" class="field-error">{{ errors[field] }}</span>
        </label>
      </div>
      <label class="form-field">
        {{ t("eventDescription") }}
        <textarea v-model.trim="form.description" name="description" rows="3" maxlength="2000" :aria-invalid="!!errors.description"></textarea>
        <span v-if="errors.description" class="field-error">{{ errors.description }}</span>
      </label>
      <label class="form-field">
        {{ t("eventPrize") }}
        <input v-model.trim="form.prize" name="prize" maxlength="100" :placeholder="t('noPrize')" :aria-invalid="!!errors.prize" />
        <span v-if="errors.prize" class="field-error">{{ errors.prize }}</span>
      </label>
    </section>
    <section class="panel competition-info">
      <h2>{{ t("eventDates") }}</h2>
      <p class="event-hint"><Icon name="clock" :size="15" /> {{ t("eventZone") }} · {{ zone }}</p>
      <label v-for="(label, field) in dates" :key="field" class="form-field">
        {{ t(label) }}
        <input v-model="form[field]" :name="field" type="datetime-local" required :aria-invalid="!!errors[field]" />
        <span v-if="errors[field]" class="field-error" role="alert">{{ errors[field] }}</span>
      </label>
      <div class="event-pair">
        <label v-for="field in ['min_teams', 'max_teams']" :key="field" class="form-field">
          {{ t(field === 'min_teams' ? 'eventMinimum' : 'eventMaximum') }}
          <input v-model.number="form[field]" :name="field" type="number" min="2" max="32" inputmode="numeric" required :aria-invalid="!!errors[field]" />
          <span v-if="errors[field]" class="field-error" role="alert">{{ errors[field] }}</span>
        </label>
      </div>
      <p class="event-hint">{{ t("eventStartHelp") }}</p>
      <p class="event-hint">{{ t("eventRoundTiming") }}</p>
      <div v-if="error" class="error-message" role="alert">{{ error }}</div>
      <button class="button button-primary auth-submit" :disabled="busy">
        {{ t(busy ? "submitting" : "eventCreate") }}<Icon name="arrow" :size="16" />
      </button>
    </section>
  </form>
</template>
