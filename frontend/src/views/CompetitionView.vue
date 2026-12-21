<script setup>
import { computed, ref, watch } from "vue";
import { useRoute } from "vue-router";
import EventParticipants from "../components/EventParticipants.vue";
import EventBracket from "../components/EventBracket.vue";
import FollowButton from "../components/FollowButton.vue";
import Icon from "../components/Icon.vue";
import MatchList from "../components/MatchList.vue";
import TeamBadge from "../components/TeamBadge.vue";
import { date, locale, t } from "../i18n";
import { state, competitionById, gameById, teamById, registrationStatus } from "../state";

const route = useRoute();
const tab = ref("overview");
const selectedMatch = ref(null);
const filter = ref("all");
const teamFilter = ref(null);
const competition = computed(() => competitionById(route.params.id));
const game = computed(() => gameById(competition.value?.game_id));
const demo = computed(() => competition.value?.demo);
const isLeague = computed(() => competition.value?.format === "league");
const manager = computed(() => !demo.value && !!state.user &&
  (state.user.is_admin || state.user.id === competition.value?.organizer_id));
const matches = computed(() =>
  state.catalog.matches.filter((match) => match.competition_id === competition.value?.id)
    .sort((a, b) => a.round - b.round || a.slot - b.slot),
);
const standings = computed(() => state.catalog.standings[route.params.id] || []);
const champion = computed(() => {
  if (competition.value?.status !== "finished") return;
  if (isLeague.value) return teamById(standings.value[0]?.team_id);
  const final = matches.value.at(-1);
  if (final?.status === "finished") {
    return teamById(final.score_a > final.score_b ? final.team_a_id : final.team_b_id);
  }
});
const tabs = computed(() => ["overview", isLeague.value ? "standings" : "bracket", "matches"]);
const stats = computed(() => {
  const counts = { scheduled: 0, pending: 0, disputed: 0, finished: 0 };
  for (const match of matches.value) counts[match.status]++;
  return counts;
});
const dates = {
  registration_starts_at: "eventOpens",
  registration_ends_at: "registrationUntil",
  starts_at: "starts",
};
const filtered = computed(() =>
  matches.value.filter((match) =>
    (filter.value === "all" || match.status === filter.value) &&
    (!teamFilter.value || [match.team_a_id, match.team_b_id].includes(teamFilter.value)),
  ),
);

function switchTab(name, matchId = null, status = "all") {
  tab.value = name;
  selectedMatch.value = matchId;
  filter.value = status;
  teamFilter.value = null;
}
watch(() => route.fullPath, () => {
  const match = Number(route.query.match);
  if (match || route.query.tab === "matches") switchTab("matches", match || null);
  else switchTab("overview");
}, { immediate: true });
</script>

<template>
  <template v-if="competition">
    <div class="event-nav">
      <RouterLink class="back-link" :to="{ path: '/competitions', query: { format: competition.format } }"><Icon name="arrow" :size="17" />{{ t("back") }}</RouterLink>
      <span v-if="demo" class="demo-label">{{ t("demo") }} · {{ t("sampleShort") }}</span>
      <FollowButton type="competitions" :id="competition.id" />
    </div>
    <section class="competition-banner event-banner" :data-game="competition.game_id" :style="{ '--game-color': game?.color }">
      <div class="competition-banner-content">
        <div class="banner-tags">
          <span class="game-label">{{ game?.name }}</span>
          <span class="status-pill" :class="competition.status">
            <span class="status-dot"></span>{{ t(registrationStatus(competition)) }}
          </span>
        </div>
        <h1>{{ competition.name }}</h1>
        <p v-if="champion" class="event-champion">
          <Icon name="trophy" :size="17" /> {{ t("eventChampion") }} · {{ champion.name }}
        </p>
        <p v-else-if="competition.organizer_name">{{ t("eventOrganizer") }} · {{ competition.organizer_name }}</p>
        <div class="banner-meta">
          <span><Icon name="trophy" :size="17" />{{ t(competition.format) }}</span>
          <span><Icon name="teams" :size="17" />{{ t("teamCount") }} · {{ competition.teams.length }}</span>
          <span><Icon name="calendar" :size="17" />{{ date(competition.starts_at, true) }}</span>
        </div>
      </div>
    </section>
    <div class="detail-tabs" role="tablist">
      <button
        v-for="item in tabs" :key="item" :id="`tab-${item}`" role="tab"
        :aria-selected="tab === item" :aria-controls="`panel-${item}`"
        :class="{ active: tab === item }" @click="switchTab(item)"
      >
        {{ t(`${item}Tab`) }}
      </button>
    </div>
    <div :id="`panel-${tab}`" role="tabpanel" :aria-labelledby="`tab-${tab}`">
      <div v-if="tab === 'overview'" class="competition-overview event-overview">
        <div>
          <section class="panel about-panel">
            <h2>{{ t("aboutCompetition") }}</h2>
            <p v-if="competition.description?.[locale]" class="event-description">{{ competition.description[locale] }}</p>
            <p>{{ t(isLeague ? "eventLeague" : "eventCup") }}</p>
            <div v-if="isLeague" class="event-scoring">
              <span>{{ t("eventWin") }} <b>{{ competition.win_points ?? 3 }} {{ t("eventPts") }}</b></span>
              <span>{{ t("eventDraw") }} <b>{{ competition.draw_points ?? 1 }} {{ t("eventPts") }}</b></span>
              <span>{{ t("eventLoss") }} <b>{{ competition.loss_points ?? 0 }} {{ t("eventPts") }}</b></span>
            </div>
            <p v-if="!demo">{{ t(isLeague ? "eventTieBreak" : "eventSeeding") }}</p>
            <div v-if="demo" class="sample-notice">
              <Icon name="info" :size="18" /><span>{{ t("eventReadOnly") }}</span>
            </div>
          </section>
          <section v-if="matches.length" class="content-section">
            <div class="section-heading">
              <h2>{{ t("eventStats") }}</h2>
              <button class="text-link" @click="switchTab('matches')">{{ t("viewAll") }} <Icon name="arrow" :size="16" /></button>
            </div>
            <div class="event-stats">
              <button v-for="(count, status) in stats" :key="status" class="panel" @click="switchTab('matches', null, status)">
                <strong>{{ count }}</strong><span>{{ t(`fixture_${status}`) }}</span>
              </button>
            </div>
          </section>
          <EventParticipants :key="competition.id" :competition="competition" :manager="manager"
            @started="switchTab(isLeague ? 'matches' : 'bracket')" />
        </div>
        <aside class="panel competition-info">
          <span class="eyebrow">{{ t("details") }}</span>
          <div class="prize-display">
            <span class="prize-icon"><Icon name="trophy" :size="25" /></span>
            <span><small>{{ t("prize") }}</small><strong>{{ competition.prize || t("noPrize") }}</strong></span>
          </div>
          <div v-if="competition.organizer_name" class="detail-row">
            <span>{{ t("eventOrganizer") }}</span><strong>{{ competition.organizer_name }}</strong>
          </div>
          <div class="detail-row"><span>{{ t("format") }}</span><strong>{{ t(competition.format) }}</strong></div>
          <div v-for="(label, field) in dates" :key="field" class="detail-row">
            <span>{{ t(label) }}</span><strong>{{ date(competition[field], true) }}</strong>
          </div>
          <div v-if="competition.min_teams" class="detail-row">
            <span>{{ t("eventMinimum") }}</span><strong>{{ competition.min_teams }}</strong>
          </div>
          <div class="capacity-label">
            <span>{{ t("capacity") }}</span><strong>{{ competition.teams.length }} / {{ competition.max_teams }}</strong>
          </div>
          <div class="capacity-track"><span :style="{ width: `${100 * competition.teams.length / competition.max_teams}%` }"></span></div>
        </aside>
      </div>
      <div v-else-if="tab === 'standings'" class="panel table-panel">
        <div class="panel-heading">
          <h2>{{ t("standingsTab") }}</h2>
          <span v-if="competition.round" class="muted">{{ t("matchday") }} {{ competition.round }}</span>
        </div>
        <div v-if="standings.length" class="table-scroll">
          <table class="standings-table">
            <thead>
              <tr>
                <th>#</th>
                <th v-for="label in ['tableTeam','played','won','drawn','lost','points']" :key="label">{{ t(label) }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, index) in standings" :key="row.team_id">
                <td><span class="table-rank" :class="{ first: index === 0 }">{{ index + 1 }}</span></td>
                <td>
                  <button class="table-team" @click="state.selectedTeam = teamById(row.team_id)">
                    <TeamBadge :team="teamById(row.team_id)" size="small" />{{ teamById(row.team_id)?.name }}
                  </button>
                </td>
                <td>{{ row.played }}</td>
                <td class="win-cell">{{ row.wins }}</td>
                <td>{{ row.draws }}</td>
                <td>{{ row.losses }}</td>
                <td class="points-cell">{{ row.points }}</td>
              </tr>
            </tbody>
          </table>
          <p class="table-legend">{{ t("tableLegend") }}</p>
        </div>
        <p v-else class="empty-inline">{{ t("eventAwaitingStart") }}</p>
      </div>
      <EventBracket v-else-if="tab === 'bracket'" :competition="competition" :matches="matches" :champion="champion"
        @select="switchTab('matches', $event)" />
      <section v-else>
        <div class="section-heading event-filter">
          <h2>{{ t("schedule") }} <span class="count-badge">{{ filtered.length }}</span></h2>
          <div v-if="matches.length" class="event-filters">
            <select v-model="teamFilter" :aria-label="t('tableTeam')" @change="selectedMatch = null">
              <option :value="null">{{ t("eventAllTeams") }}</option>
              <option v-for="id in competition.teams" :key="id" :value="id">{{ teamById(id)?.name }}</option>
            </select>
            <select v-model="filter" :aria-label="t('status')" @change="selectedMatch = null">
              <option value="all">{{ t("all") }}</option>
              <option v-for="(count, status) in stats" :key="status" :value="status">{{ t(`fixture_${status}`) }} · {{ count }}</option>
            </select>
          </div>
        </div>
        <p v-if="!demo && filtered.length" class="event-schedule-hint">{{ t("fixtureHelp") }}</p>
        <MatchList v-if="matches.length" :key="competition.id" :matches="filtered" :competition="competition"
          :selected="selectedMatch" :manager="manager" />
        <p v-else class="panel empty-inline">{{ t(demo ? "sampleShort" : "eventAwaitingStart") }}</p>
      </section>
    </div>
  </template>
  <div v-else class="empty-state">
    <h1>{{ t("notFound") }}</h1>
    <RouterLink to="/competitions" class="button button-primary">{{ t("back") }}</RouterLink>
  </div>
</template>
