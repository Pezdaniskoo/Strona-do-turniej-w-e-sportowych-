<script setup>
import { computed } from "vue";
import CompetitionCard from "../components/CompetitionCard.vue";
import TeamCard from "../components/TeamCard.vue";
import Icon from "../components/Icon.vue";
import MatchCenter from "../components/MatchCenter.vue";
import { t } from "../i18n";
import { state } from "../state";

const featured = computed(() => [...state.catalog.competitions]
  .sort((a, b) => a.demo - b.demo || Number(b.featured) - Number(a.featured)).slice(0, 3));
const totals = computed(() => [
  ["activeCompetitions", state.catalog.competitions.filter(item => !item.demo && item.status !== "finished").length],
  ["registeredTeams", state.catalog.teams.filter(team => !team.demo && !team.is_blocked).length],
  ["gamesAvailable", state.catalog.games.length],
]);
</script>

<template>
  <div class="home">
    <section class="season-banner">
      <div class="season-label">{{ t("heroLabel") }}</div>
      <h1>{{ t("heroOne") }}<br /><span>{{ t("heroTwo") }}</span></h1>
      <div class="season-actions">
        <RouterLink to="/competitions" class="button button-primary">
          {{ t("explore") }} <Icon name="arrow" :size="18" />
        </RouterLink>
        <RouterLink to="/teams" class="button">{{ t("findTeam") }}</RouterLink>
      </div>
    </section>
    <section>
      <div class="section-heading">
        <h2>{{ t("chooseGame") }}</h2>
        <RouterLink to="/competitions" class="text-link">{{ t("viewAllGames") }}<Icon name="arrow" :size="17" /></RouterLink>
      </div>
      <div class="game-covers">
        <RouterLink v-for="game in state.catalog.games" :key="game.id" :data-game="game.id"
          :to="{ path: '/competitions', query: { game: game.id } }">
          <span>{{ game.name }}</span><Icon name="arrow" :size="18" />
        </RouterLink>
      </div>
    </section>
    <section class="home-matches">
      <div class="section-heading">
        <h2>{{ t("matchesTab") }}</h2>
        <RouterLink to="/matches" class="text-link">{{ t("matchViewAll") }}<Icon name="arrow" :size="17" /></RouterLink>
      </div>
      <MatchCenter compact />
    </section>
    <section v-if="featured.length">
      <div class="section-heading">
        <h2>{{ t("featured") }}</h2>
        <RouterLink to="/competitions" class="text-link">{{ t("viewAll") }}<Icon name="arrow" :size="17" /></RouterLink>
      </div>
      <div class="competition-grid">
        <CompetitionCard v-for="event in featured" :key="event.id" :competition="event" />
      </div>
    </section>
    <section v-if="state.catalog.teams.length">
      <div class="section-heading">
        <h2>{{ t("teamSpotlight") }}</h2>
        <RouterLink to="/teams" class="text-link">{{ t("viewAll") }}<Icon name="arrow" :size="17" /></RouterLink>
      </div>
      <div class="teams-grid">
        <TeamCard v-for="team in state.catalog.teams.slice(0, 4)" :key="team.id" :team="team" />
      </div>
    </section>
    <dl class="season-stats">
      <div v-for="[key, count] in totals" :key="key"><dt>{{ t(key) }}</dt><dd>{{ count }}</dd></div>
    </dl>
  </div>
</template>
