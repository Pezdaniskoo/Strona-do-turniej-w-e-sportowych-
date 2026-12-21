<script setup>
import { computed } from "vue";
import Icon from "./Icon.vue";
import { date, t } from "../i18n";
import { gameById, registrationStatus } from "../state";
import "../browse.css";

const props = defineProps({ competition: Object });
const game = computed(() => gameById(props.competition.game_id));
const status = computed(() => registrationStatus(props.competition));
</script>

<template>
  <RouterLink :to="'/competitions/' + competition.id" class="competition-card arena-event">
    <div class="arena-event-cover" :data-game="competition.game_id">
      <span>
        <i :style="{ background: game?.color }"></i>
        {{ game?.name }}
      </span>
    </div>
    <div class="arena-event-copy">
      <div class="arena-event-byline">
        <b>{{ t(competition.format === "cup" ? "browseCup" : "league") }}</b>
        <span>{{ competition.demo ? t("demo") : competition.organizer_name }}</span>
      </div>
      <h3>{{ competition.name }}</h3>
      <div class="arena-event-meta">
        <time :datetime="competition.starts_at">
          <Icon name="calendar" :size="15" />{{ date(competition.starts_at, true) }}
        </time>
        <span>
          <Icon name="teams" :size="16" />{{ competition.team_count }}/{{ competition.max_teams }} {{ t("spots") }}
        </span>
      </div>
    </div>
    <div class="arena-event-actions">
      <span class="status-pill" :class="status">
        <span class="status-dot"></span>{{ t(status) }}
      </span>
      <span class="arena-event-details">{{ t("details") }}<Icon name="arrow" :size="18" /></span>
    </div>
  </RouterLink>
</template>
