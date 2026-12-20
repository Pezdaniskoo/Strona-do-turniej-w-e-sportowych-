<script setup>
import { computed, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import Icon from "../components/Icon.vue";
import CompetitionCard from "../components/CompetitionCard.vue";
import TeamCard from "../components/TeamCard.vue";
import { t } from "../i18n";
import { gameById, registrationStatus, state } from "../state";

const props = defineProps({ type: String });
const route = useRoute();
const router = useRouter();
const isTeams = computed(() => props.type === "teams");
const format = computed(() =>
  !isTeams.value && ["cup", "league"].includes(route.query.format) ? route.query.format : undefined,
);
const pages = {
  cup: { title: "browseCups", create: "browseCreateCup", empty: "browseFirstCup", help: "browseCupHelp" },
  league: { title: "browseLeagues", create: "browseCreateLeague", empty: "browseFirstLeague", help: "browseLeagueHelp" },
  competitions: { title: "competitions", create: "eventCreate", empty: "browseFirstEvent", help: "browseEventHelp" },
  teams: { title: "teams", create: "createTeam", empty: "browseFirstTeam", help: "browseTeamHelp" },
};
const page = computed(() => pages[format.value || props.type]);
const game = computed(() => gameById(route.query.game));
const createLink = computed(() => ({
  path: isTeams.value ? "/teams/new" : "/competitions/new",
  query: { format: format.value, game: game.value?.id },
}));

const query = ref("");
const hideSamples = ref(false);
const status = ref("active");
const statuses = ["all", "active", "upcomingSignups", "registration", "closedSignups", "live", "finished"];
watch([page, () => route.query.q], () => {
  query.value = String(route.query.q || "");
  status.value = query.value ? "all" : "active";
}, { immediate: true });

const entries = computed(() => state.catalog[props.type].filter((item) =>
  !format.value || item.format === format.value,
));
const gameEntries = computed(() => entries.value.filter((item) => !game.value || item.game_id === game.value.id));
const hasSamples = computed(() => gameEntries.value.some((item) => item.demo));
const visible = computed(() => gameEntries.value.filter((item) =>
  !hideSamples.value || !item.demo,
));
const matches = computed(() => {
  const keyword = query.value.trim().toLocaleLowerCase();
  return visible.value.filter((item) =>
    (item.name + " " + (item.tag || "")).toLocaleLowerCase().includes(keyword),
  );
});
const finished = computed(() => matches.value.filter((item) => item.status === "finished").length);
const active = computed(() => matches.value.length - finished.value);
const results = computed(() => {
  if (isTeams.value || status.value === "all") return matches.value;
  return matches.value.filter((item) => status.value === "active"
    ? item.status !== "finished"
    : registrationStatus(item) === status.value,
  );
});

function setGame(id) {
  router.replace({ query: { ...route.query, game: id } });
}
function clear() {
  hideSamples.value = false;
  query.value = "";
  status.value = "all";
  router.replace({ query: { format: format.value } });
}
</script>

<template>
  <div class="arena-directory">
    <div class="directory-header">
      <h1>{{ t(page.title) }}</h1>
      <RouterLink v-if="visible.length" :to="createLink" class="button button-primary button-small">
        <span aria-hidden="true">+</span> {{ t(page.create) }}
      </RouterLink>
    </div>

    <div v-if="!isTeams && visible.length" class="directory-tabs" role="group" :aria-label="t('status')">
      <button :aria-pressed="status !== 'finished' && status !== 'all'" @click="status = 'active'">
        {{ t("browseActive") }} <span>{{ active }}</span>
      </button>
      <button :aria-pressed="status === 'finished'" @click="status = 'finished'">
        {{ t("finished") }} <span>{{ finished }}</span>
      </button>
    </div>

    <div class="directory-filters">
      <div class="game-filters" role="group" :aria-label="t('allGames')">
        <button :class="{ active: !game }" :aria-pressed="!game" @click="setGame()">
          <Icon name="game" :size="17" />{{ t("allGames") }}
        </button>
        <button
          v-for="item in state.catalog.games"
          :key="item.id"
          :class="{ active: game === item }"
          :aria-pressed="game === item"
          :title="item.name"
          @click="setGame(item.id)"
        >
          <span class="game-filter-dot" :style="{ background: item.color }"></span>{{ item.short_name }}
        </button>
      </div>
      <div v-if="visible.length" class="browse-search">
        <Icon name="search" :size="17" />
        <input
          v-model="query"
          :placeholder="t(isTeams ? 'searchTeams' : 'search')"
          :aria-label="t(isTeams ? 'searchTeams' : 'search')"
        />
        <button v-if="query" class="icon-button" :aria-label="t('browseClearSearch')" @click="query = ''">
          <Icon name="close" :size="15" />
        </button>
      </div>
    </div>

    <div v-if="visible.length || hasSamples" class="directory-results">
      <span role="status">{{ t("results") }} <b>{{ results.length }}</b></span>
      <label v-if="hasSamples" class="hide-samples">
        <input v-model="hideSamples" type="checkbox" /> {{ t("hideSamples") }}
      </label>
      <select v-if="!isTeams && visible.length" v-model="status" :aria-label="t('status')">
        <option v-for="value in statuses" :key="value" :value="value">
          {{ t(value === "active" ? "browseActive" : value) }}
        </option>
      </select>
    </div>

    <section v-if="!visible.length" class="directory-welcome" :data-game="game?.id">
      <span v-if="game" class="eyebrow">{{ game.name }}</span>
      <h2>{{ t(page.empty) }}</h2>
      <p>{{ t(page.help) }}</p>
      <RouterLink :to="createLink" class="button button-primary">
        {{ t(page.create) }} <Icon name="arrow" :size="17" />
      </RouterLink>
    </section>
    <div v-else-if="results.length" :class="isTeams ? 'teams-grid' : 'directory-list'">
      <template v-for="item in results" :key="item.id">
        <TeamCard v-if="isTeams" :team="item" />
        <CompetitionCard v-else :competition="item" />
      </template>
    </div>
    <section v-else class="directory-empty">
      <Icon name="search" :size="27" />
      <h2>{{ t("browseNoResults") }}</h2>
      <button v-if="matches.length" class="button button-secondary" @click="status = active ? 'active' : 'finished'">
        {{ t(active ? "browseShowActive" : "browseShowFinished") }}
      </button>
      <button v-else class="button button-secondary" @click="clear">{{ t("clearFilters") }}</button>
    </section>
  </div>
</template>
