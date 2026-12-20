<script setup>
import { computed, ref } from "vue";
import Modal from "./Modal.vue";
import Icon from "./Icon.vue";
import TeamBadge from "./TeamBadge.vue";
import FollowButton from "./FollowButton.vue";
import { t } from "../i18n";
import { state, gameById, mutate, useAction } from "../state";

const team = computed(() => state.selectedTeam);
const captain = computed(() => state.user?.id === team.value.captain_id && !team.value.is_blocked);
const { busy, error, run } = useAction();
const address = ref("");
const sent = ref(false);
const removing = ref(null);

function invite() {
  run(async () => {
    const value = address.value.trim();
    const player = /^#?\d+$/.test(value) ? { user_id: value.replace("#", "") } : { email: value };
    await mutate("/api/teams/" + team.value.id + "/invitations", player);
    address.value = "";
    sent.value = true;
  });
}

function remove(player) {
  run(async () => {
    await mutate("/api/teams/" + team.value.id + "/members/" + player.id, {}, "DELETE");
    removing.value = null;
    if (player.id === state.user?.id) state.selectedTeam = null;
  });
}
</script>

<template>
  <Modal panel="team-modal" label="closeProfile" aria-labelledby="team-title" :busy="busy" @close="state.selectedTeam = null">
    <div class="team-profile-banner" :style="{ '--team-color': team.color }">
      <TeamBadge :team="team" size="large" />
    </div>
    <div class="team-profile-content">
      <span class="eyebrow">{{ gameById(team.game_id)?.name }} · {{ team.tag }}</span>
      <h2 id="team-title">{{ team.name }}</h2>
      <p v-if="team.is_blocked" class="error-message">{{ t("blocked") }}</p>
      <div v-else class="team-actions">
        <FollowButton type="teams" :id="team.id" />
        <RouterLink v-if="captain" class="button button-secondary button-small"
          :to="'/teams/' + team.id + '/edit'" @click="state.selectedTeam = null">{{ t("editTeam") }}</RouterLink>
      </div>
      <div class="team-profile-stats">
        <div v-for="key in ['wins','losses','members']" :key="key">
          <strong>{{ team[key] }}</strong><span>{{ t(key) }}</span>
        </div>
      </div>
      <div class="detail-row"><span>{{ t("captain") }}</span><strong>{{ team.captain }}</strong></div>
      <div v-if="team.demo" class="sample-notice"><Icon name="info" :size="18" />{{ t("sampleNote") }}</div>
      <div v-for="player in team.roster.filter(p => p.id !== team.captain_id)" :key="player.id" class="roster-line">
        <span>{{ player.name }} · #{{ player.id }}</span>
        <template v-if="!team.is_blocked && (captain || player.id === state.user?.id)">
          <button v-if="removing !== player.id" :disabled="busy" @click="removing = player.id">
            {{ t(captain ? "removePlayer" : "leaveTeam") }}
          </button>
          <template v-else>
            <button :disabled="busy" @click="remove(player)">{{ t("confirmAction") }}</button>
            <button :disabled="busy" @click="removing = null">{{ t("eventCancel") }}</button>
          </template>
        </template>
      </div>
      <form v-if="captain" class="invite-form" @submit.prevent="invite">
        <label class="form-field">{{ t("inviteAddress") }}
          <input v-model="address" required maxlength="254" placeholder="nick@example.com / #12" @input="sent = false" />
        </label>
        <button class="button button-primary button-small" :disabled="busy">{{ t("invitePlayer") }}</button>
        <p v-if="sent" class="invite-sent" role="status">{{ t("inviteSent") }}</p>
      </form>
      <p v-if="error" class="field-error" role="alert">{{ error }}</p>
    </div>
  </Modal>
</template>
