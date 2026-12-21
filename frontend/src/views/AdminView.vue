<script setup>
import { computed, ref, watch } from "vue";
import { api, mutate, state, useAction, competitionById, teamById } from "../state";
import { t } from "../i18n";

const tab = ref("users");
const data = ref(null);
const { busy, error, run } = useAction();
const disputes = computed(() => state.catalog.matches.filter(match => match.status === "disputed"));
const rows = computed(() => tab.value === "disputes" ? disputes.value : data.value[tab.value]);

watch(() => [state.user, state.activity], async (_, __, onCleanup) => {
  if (!state.user?.is_admin) {
    data.value = null;
    return;
  }
  let current = true;
  onCleanup(() => { current = false; });
  try {
    const result = await api("/api/admin");
    if (current) data.value = result;
  } catch (e) {
    if (current) error.value = e.message;
  }
}, { immediate: true });

function manage(row) {
  if (tab.value === "registrations") {
    if (confirm(t("confirmRemoval"))) {
      run(() => mutate("/api/competitions/" + row.competition_id + "/registrations/" + row.team_id, {}, "DELETE"));
    }
  } else {
    run(() => mutate("/api/admin/" + tab.value + "/" + row.id, { is_blocked: !row.is_blocked }, "PATCH"));
  }
}
</script>

<template>
  <div class="page-heading"><h1>{{ t("admin") }}</h1></div>
  <p v-if="!state.user?.is_admin" class="muted">{{ t("noAccess") }}</p>
  <template v-else>
    <p v-if="error" class="error-message" role="alert">{{ error }}</p>
    <section v-if="data" class="panel community-panel">
      <div class="game-filters admin-tabs">
        <button v-for="name in ['users','teams','registrations','disputes','logs']" :key="name"
          :class="{active: tab === name}" @click="tab = name; error = ''">
          {{ t(name) }} · {{ name === "disputes" ? disputes.length : data[name].length }}
        </button>
      </div>
      <p v-if="tab === 'logs'" class="muted">{{ t("logsHint") }}</p>
      <p v-if="!rows.length" class="muted">{{ t("noEntries") }}</p>
      <div v-for="row in rows" :key="row.id" class="community-line">
        <template v-if="tab === 'logs'">
          <small>{{ row.created_at }}</small><strong>{{ row.action }}</strong><span>#{{ row.user_id || "–" }}</span>
        </template>
        <template v-else-if="tab === 'registrations'">
          <strong>{{ row.team_name }}</strong>
          <RouterLink class="text-link" :to="'/competitions/' + row.competition_id">{{ row.competition_name }}</RouterLink>
          <button v-if="row.status === 'registration'" class="button button-small button-secondary" :disabled="busy"
            @click="manage(row)">{{ t("decline") }}</button>
        </template>
        <template v-else-if="tab === 'disputes'">
          <strong>{{ teamById(row.team_a_id)?.name }} – {{ teamById(row.team_b_id)?.name }}</strong>
          <RouterLink class="text-link" :to="'/competitions/' + row.competition_id + '?tab=matches&match=' + row.id">
            {{ competitionById(row.competition_id)?.name }} →
          </RouterLink>
        </template>
        <template v-else>
          <strong>#{{ row.id }} · {{ row.name }} {{ row.is_admin ? ' · ' + t('admin') : '' }}</strong>
          <small>{{ row.email || row.tag }}</small>
          <button v-if="tab !== 'users' || row.id !== state.user.id" :disabled="busy"
            class="button button-small" :class="row.is_blocked ? 'button-primary' : 'button-secondary'"
            @click="manage(row)">{{ t(row.is_blocked ? "unblock" : "block") }}</button>
        </template>
      </div>
    </section>
  </template>
</template>
