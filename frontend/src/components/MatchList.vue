<script setup>
import { nextTick, ref, watch } from "vue";
import { RouterLink } from "vue-router";
import Icon from "./Icon.vue";
import TeamBadge from "./TeamBadge.vue";
import MatchDetails from "./MatchDetails.vue";
import { date, t } from "../i18n";
import { competitionById, state, teamById } from "../state";
import "../tournament.css";

const props = defineProps({
  matches: Array, competition: Object, selected: Number, manager: Boolean,
});
const expanded = ref(null);
watch(() => props.selected, async (id) => {
  expanded.value = id;
  if (!id) return;
  await nextTick();
  document.getElementById(`match-${id}`)?.scrollIntoView({ block: "center" });
}, { immediate: true });

function rowProps(match) {
  if (!props.competition) return { to: `/competitions/${match.competition_id}?tab=matches&match=${match.id}` };
  return {
    "aria-expanded": expanded.value === match.id,
    onClick: () => { expanded.value = expanded.value === match.id ? null : match.id; },
  };
}
</script>

<template>
  <div class="match-list">
    <article v-for="match in matches" :key="match.id" class="fixture" :id="`match-${match.id}`">
      <component :is="competition ? 'button' : RouterLink" class="match-row" v-bind="rowProps(match)">
        <span class="match-context">
          <span v-if="competition">
            {{ t(competition.format === 'league' ? 'matchday' : 'round') }} {{ match.round }}
            · <b :class="match.status">{{ t(`fixture_${match.status}`) }}</b>
          </span>
          <span v-else>
            {{ competitionById(match.competition_id)?.name }}
            <template v-if="match.demo"> · {{ t("demo") }}</template>
          </span>
          <small>{{ date(match.scheduled_at, true) }}</small>
        </span>
        <span class="match-teams">
          <span class="match-team left">
            <span>{{ teamById(match.team_a_id)?.name || t("awaiting") }}</span>
            <TeamBadge :team="teamById(match.team_a_id)" size="small" />
          </span>
          <strong class="match-score" :class="{ finished: match.status === 'finished' }">
            {{ match.score_a == null ? "VS" : `${match.score_a} : ${match.score_b}` }}
          </strong>
          <span class="match-team right">
            <TeamBadge :team="teamById(match.team_b_id)" size="small" />
            <span>{{ teamById(match.team_b_id)?.name || t("awaiting") }}</span>
          </span>
        </span>
        <Icon class="match-arrow" name="chevron" :size="18" />
      </component>
      <MatchDetails v-if="competition && expanded === match.id" :key="state.user?.id"
        :match="match" :competition="competition" :manager="manager" />
    </article>
    <p v-if="!matches.length" class="empty-inline">{{ t(competition ? "noResults" : "noMatches") }}</p>
  </div>
</template>
