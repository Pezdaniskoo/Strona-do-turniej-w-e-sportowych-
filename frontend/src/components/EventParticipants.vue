<script setup>
import { computed, ref, watch } from "vue";
import Icon from "./Icon.vue";
import TeamBadge from "./TeamBadge.vue";
import { date, t } from "../i18n";
import { mutate, openAuth, registrationStatus, state, teamById, useAction } from "../state";

const props = defineProps({ competition: Object, manager: Boolean });
const emit = defineEmits(["started"]);
const choice = ref(null);
const removing = ref(null);
const { busy, error, run } = useAction();
const path = `/api/competitions/${props.competition.id}`;
const deadline = ref("");
const extended = ref(false);
const editable = computed(() => !props.competition.demo && props.competition.status === "registration");
const status = computed(() => registrationStatus(props.competition));
const accepting = computed(() => status.value === "registration");
const entrants = computed(() => props.competition.teams.map(teamById).filter(Boolean));
const full = computed(() => entrants.value.length >= props.competition.max_teams);
const enoughTeams = computed(() => entrants.value.length >= props.competition.min_teams);
const eligible = computed(() => {
  if (!state.user || !editable.value || !accepting.value) return [];
  const members = new Set(entrants.value.flatMap((team) => team.roster.map((player) => player.id)));
  return state.catalog.teams.filter((team) =>
    !team.demo && !team.is_blocked &&
    team.game_id === props.competition.game_id &&
    team.captain_id === state.user.id &&
    !props.competition.teams.includes(team.id) &&
    !team.roster.some((player) => members.has(player.id)),
  );
});
const entered = computed(() => entrants.value.some((team) => team.captain_id === state.user?.id));
watch(eligible, (teams) => {
  if (!teams.some((team) => team.id === choice.value)) choice.value = teams[0]?.id;
}, { immediate: true });

function canRemove(team) {
  return editable.value && !team.demo &&
    (props.manager || (accepting.value && !team.is_blocked && team.captain_id === state.user?.id));
}

function register() {
  return mutate(`${path}/registrations`, { team_id: choice.value });
}

async function extend() {
  const end = new Date(deadline.value);
  if (!(end > Date.now() && end > new Date(props.competition.registration_ends_at))) {
    error.value = t("eventExtendError");
    return;
  }
  await mutate(`${path}/extend`, { registration_ends_at: end.toISOString() });
  deadline.value = "";
  extended.value = true;
}

async function start() {
  await mutate(`${path}/start`);
  emit("started");
}

async function remove(teamId) {
  await mutate(`${path}/registrations/${teamId}`, {}, "DELETE");
  removing.value = null;
}
</script>

<template>
  <section class="content-section">
    <div class="section-heading">
      <h2>{{ t("participants") }} <span class="count-badge">{{ entrants.length }}</span></h2>
    </div>
    <div v-if="editable" class="panel event-signup">
      <template v-if="accepting">
        <p v-if="entered" class="event-entered"><Icon name="check" :size="16" /> {{ t("eventEntered") }}</p>
        <p v-else-if="full">{{ t("eventFull") }}</p>
        <button v-else-if="!state.user" class="button button-primary" @click="openAuth()">{{ t("eventSignUpGuest") }}</button>
        <form v-else-if="eligible.length" class="event-actions" @submit.prevent="run(register)">
          <label class="form-field">
            {{ t("eventYourTeam") }}
            <select v-model="choice" name="team_id" required :disabled="busy">
              <option v-for="team in eligible" :key="team.id" :value="team.id">{{ team.name }}</option>
            </select>
          </label>
          <button class="button button-primary" :disabled="busy">{{ t("eventSignUp") }}</button>
        </form>
        <div v-else>
          <p>{{ t("eventNeedTeam") }}</p>
          <RouterLink class="text-link" to="/teams/new">{{ t("createTeam") }} <Icon name="arrow" :size="15" /></RouterLink>
        </div>
      </template>
      <p v-else>{{ t(status) }}</p>
      <div v-if="manager" class="event-start">
        <p role="status" :class="{ 'event-entered': extended }">
          {{ t(extended ? "eventExtended" : "registrationUntil") }} <strong>{{ date(competition.registration_ends_at, true) }}</strong>
        </p>
        <form class="event-actions" @submit.prevent="run(extend)">
          <label class="form-field">
            {{ t("eventNewDeadline") }}
            <input v-model="deadline" type="datetime-local" name="registration_ends_at" required
              :disabled="busy" @input="extended = false" />
          </label>
          <button class="button button-secondary" :disabled="busy">{{ t("eventExtend") }}</button>
        </form>
        <p>{{ t("eventExtendHelp") }}</p>
        <p v-if="!enoughTeams">{{ t("eventMinimum") }} · {{ competition.min_teams }}</p>
        <p v-else>{{ t("eventStartHelp") }}</p>
        <button class="button button-primary button-small" :disabled="busy || status !== 'closedSignups' || !enoughTeams" @click="run(start)">
          <Icon name="bolt" :size="16" />{{ t("eventLaunch") }}
        </button>
      </div>
      <p v-if="error" class="error-message" role="alert">{{ error }}</p>
    </div>
    <div class="participant-grid">
      <div v-for="team in entrants" :key="team.id" class="event-team">
        <button class="participant" @click="state.selectedTeam = team">
          <TeamBadge :team="team" size="small" />
          <span><strong>{{ team.name }}</strong><small>{{ team.tag }}</small></span>
          <Icon name="chevron" :size="16" />
        </button>
        <template v-if="canRemove(team)">
          <div v-if="removing === team.id" class="event-actions">
            <button class="button button-secondary button-small" :disabled="busy" @click="run(() => remove(team.id))">
              {{ t("eventConfirmRemoval") }}
            </button>
            <button class="text-link" :disabled="busy" @click="removing = null">{{ t("eventCancel") }}</button>
          </div>
          <button v-else class="text-link" :disabled="busy" @click="removing = team.id">
            {{ t(team.captain_id === state.user?.id ? "eventWithdraw" : "eventRemove") }}
          </button>
        </template>
      </div>
    </div>
  </section>
</template>
