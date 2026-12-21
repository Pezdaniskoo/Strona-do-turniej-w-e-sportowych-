<script setup>
import { computed, ref } from "vue";
import Icon from "../components/Icon.vue";
import MatchCenter from "../components/MatchCenter.vue";
import { t } from "../i18n";
import { state, registrationStatus } from "../state";

const dismissed = ref(false);
const openEvent = computed(() => state.catalog.competitions.find(event =>
  !event.demo && registrationStatus(event) === "registration" && event.team_count < event.max_teams
));
</script>

<template>
  <div v-if="!dismissed" class="match-notice">
    <Icon name="megaphone" />
    <RouterLink v-if="openEvent" :to="'/competitions/' + openEvent.id">
      {{ t("registration") }} · <strong>{{ openEvent.name }}</strong>
    </RouterLink>
    <RouterLink v-else to="/competitions/new">
      {{ t("hostNotice") }} <strong>{{ t("eventCreate") }}</strong>
    </RouterLink>
    <button class="icon-button" :aria-label="t('close')" @click="dismissed = true"><Icon name="close" :size="17" /></button>
  </div>
  <h1 class="match-title">{{ t("matchTitle") }}</h1>
  <MatchCenter />
</template>
