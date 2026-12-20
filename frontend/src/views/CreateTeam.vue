<script setup>
import { computed, onUnmounted, reactive, ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import TeamBadge from "../components/TeamBadge.vue";
import { state, gameById, teamById, openAuth, mutate, useAction } from "../state";
import { t } from "../i18n";

const router = useRouter();
const route = useRoute();
const id = route.params.id;
const original = computed(() => teamById(id));
const editable = computed(() => !id || original.value?.captain_id === state.user?.id && !original.value?.is_blocked);
const locked = computed(() => id && state.catalog.competitions.some(event => event.teams.includes(Number(id))));
const team = reactive({
  name: "", tag: "",
  game_id: gameById(route.query.game)?.id || state.catalog.games[0]?.id,
  ...original.value,
});
const { busy, error, run } = useAction();
const preview = ref("");
const removeLogo = ref(false);

function chooseFile(event) {
  URL.revokeObjectURL(preview.value);
  const file = event.target.files[0];
  preview.value = file ? URL.createObjectURL(file) : "";
  removeLogo.value = false;
}
onUnmounted(() => URL.revokeObjectURL(preview.value));

function submit(event) {
  run(async () => {
    const form = new FormData(event.target);
    form.set("game_id", team.game_id);
    const data = await mutate(id ? "/api/teams/" + id : "/api/teams", form);
    await router.push("/account");
    state.selectedTeam = teamById(id || data.team.id);
  });
}
</script>

<template>
  <div class="page-heading">
    <div>
      <RouterLink class="eyebrow" to="/teams">← {{ t("teams") }}</RouterLink>
      <h1>{{ t(id ? "editTeam" : "createTeam") }}</h1>
      <p>{{ t("teamHelp") }}</p>
    </div>
  </div>
  <button v-if="!state.user" class="button button-primary" @click="openAuth()">{{ t("login") }}</button>
  <p v-else-if="!editable" class="error-message">{{ t("cannotEdit") }}</p>
  <div v-else class="account-layout">
    <section class="panel account-profile team-preview">
      <TeamBadge :team="{ color: team.color, initials: team.tag[0]?.toUpperCase(),
        logo_url: removeLogo ? null : preview || team.logo_url }" size="large" />
      <h2>{{ team.name || t("teamName") }}</h2>
      <span class="eyebrow">{{ team.tag || "TAG" }} · {{ gameById(team.game_id)?.short_name }}</span>
      <div class="detail-row"><span>{{ t("captain") }}</span><strong>{{ state.user.name }}</strong></div>
    </section>
    <form class="panel community-panel team-form" @submit.prevent="submit">
      <label class="form-field">{{ t("teamName") }}
        <input v-model="team.name" name="name" required maxlength="50" placeholder="Nova Five" />
      </label>
      <label class="form-field">{{ t("teamTag") }}
        <input v-model="team.tag" name="tag" required maxlength="8" pattern="[a-zA-Z0-9]+" :placeholder="t('tagHelp')" />
      </label>
      <label class="form-field">{{ t("eventGame") }}
        <select v-model="team.game_id" name="game_id" required :disabled="!!locked">
          <option v-for="game in state.catalog.games" :key="game.id" :value="game.id">{{ game.name }}</option>
        </select>
        <small v-if="locked" class="muted">{{ t("gameLocked") }}</small>
      </label>
      <label class="form-field">{{ t("teamLogo") }}
        <input name="logo" type="file" accept="image/png,image/jpeg" @change="chooseFile" />
        <small class="muted">{{ t("logoHelp") }}</small>
      </label>
      <label v-if="team.logo_url && !preview" class="remove-logo">
        <input v-model="removeLogo" type="checkbox" name="remove_logo" value="1" /> {{ t("removeLogo") }}
      </label>
      <p v-if="error" class="error-message" role="alert">{{ error }}</p>
      <button class="button button-primary" :disabled="busy">{{ t(id ? "saveTeam" : "createTeam") }}</button>
    </form>
  </div>
</template>
