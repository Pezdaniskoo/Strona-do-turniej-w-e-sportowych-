<script setup>
import Icon from "./Icon.vue";
import TeamBadge from "./TeamBadge.vue";
import { t } from "../i18n";
import { state, gameById } from "../state";
defineProps({ team: Object });
</script>

<template>
  <button class="team-card" @click="state.selectedTeam = team">
    <div class="team-card-top">
      <TeamBadge :team="team" /><span v-if="team.demo" class="demo-label">DEMO</span>
      <span v-else-if="team.is_blocked" class="demo-label">{{ t("blocked") }}</span>
      <span class="game-label">{{
        gameById(team.game_id)?.short_name
      }}</span>
    </div>
    <strong class="team-card-name">{{ team.name }}</strong
    ><span class="team-card-tag"
      >{{ team.tag }} <span>·</span> {{ t("members") }}: {{ team.members }}</span
    >
    <div class="team-card-bottom">
      <span
        >{{ t("wins") }}: <b>{{ team.wins }}</b>
        <span class="record-separator">/</span> {{ t("losses") }}:
        <b>{{ team.losses }}</b></span
      ><Icon name="arrow" :size="17" />
    </div>
  </button>
</template>
