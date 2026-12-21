<script setup>
import { computed } from "vue";
import Icon from "./Icon.vue";
import TeamBadge from "./TeamBadge.vue";
import { teamById } from "../state";
import { t } from "../i18n";

const props = defineProps({ competition: Object, matches: Array, champion: Object });
const emit = defineEmits(["select"]);
const rounds = computed(() => {
  const games = new Map(props.matches.map((match) => [match.id, match]));
  const grouped = [];
  for (const slot of props.competition.bracket ?? []) {
    const round = slot.round - 1;
    grouped[round] ??= [];
    grouped[round].push({ ...slot, match: games.get(slot.match_id) });
  }
  return grouped;
});
function roundTitle(round) {
  const label = ["final", "semifinal", "quarterfinal"][rounds.value.length - round];
  return label ? t(label) : `${t("round")} ${round}`;
}
function winner(slot, side) {
  if (slot.bye) return side === "a";
  const game = slot.match;
  return game?.status === "finished" && game[`score_${side}`] > game[side === "a" ? "score_b" : "score_a"];
}
</script>

<template>
  <div class="panel bracket-panel">
    <div class="panel-heading">
      <h2>{{ t("bracketTab") }}</h2>
      <span class="muted">{{ t("cup") }}</span>
    </div>
    <div v-if="rounds.length" class="bracket event-bracket">
      <section v-for="(slots, index) in rounds" :key="index" class="bracket-round">
        <h3>{{ roundTitle(index + 1) }}</h3>
        <div class="bracket-round-matches">
          <div v-for="slot in slots" :key="slot.slot" class="event-slot">
            <component :is="slot.match ? 'button' : 'div'" class="bracket-match"
              @click="slot.match && emit('select', slot.match.id)">
              <span v-for="side in ['a', 'b']" :key="side" class="bracket-team" :class="{ winner: winner(slot, side) }">
                <template v-if="slot.bye && side === 'b'"><Icon name="arrow" :size="16" />{{ t("eventBye") }}</template>
                <template v-else>
                  <TeamBadge :team="teamById(slot[`team_${side}_id`])" size="tiny" />
                  <span>{{ teamById(slot[`team_${side}_id`])?.name || t("awaiting") }}</span>
                  <strong>{{ slot.match?.status === "finished" ? slot.match[`score_${side}`] : "—" }}</strong>
                </template>
              </span>
            </component>
          </div>
        </div>
      </section>
      <div class="bracket-trophy">
        <Icon name="trophy" :size="35" /><span>{{ champion?.name || "ARENA" }}</span>
      </div>
    </div>
    <div v-else class="empty-state small-empty">
      <Icon name="trophy" :size="34" />
      <p>{{ t(competition.demo ? "sampleShort" : "eventAwaitingStart") }}</p>
    </div>
  </div>
</template>
