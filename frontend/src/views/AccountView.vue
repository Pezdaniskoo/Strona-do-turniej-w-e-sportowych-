<script setup>
import { computed } from "vue";
import Icon from "../components/Icon.vue";
import TeamBadge from "../components/TeamBadge.vue";
import { date, t } from "../i18n";
import { state, openAuth, mutate, registrationStatus, useAction, publicBuild } from "../state";

const { busy, error, run } = useAction();
const mine = computed(() => state.catalog.teams.filter(team =>
  team.roster?.some(member => member.id === state.user.id)));
const organized = computed(() => state.catalog.competitions.filter(event => event.organizer_id === state.user.id));
const followed = computed(() => ["teams", "competitions"].flatMap(type =>
  state.catalog[type].filter(item => state.following[type].includes(item.id))));

function reply(id, action) {
  run(() => mutate("/api/invitations/" + id + "/" + action));
}
</script>

<template>
  <div class="page-heading">
    <div>
      <span class="eyebrow">{{ t("account") }}</span>
      <h1>{{ t("accountTitle") }}</h1>
      <p>{{ t("accountSubtitle") }}</p>
    </div>
    <span class="page-heading-icon"><Icon name="user" :size="34" /></span>
  </div>
  <div v-if="state.user" class="account-layout">
    <section class="panel account-profile">
      <span class="user-avatar large">{{ state.user.name.slice(0, 2).toUpperCase() }}</span>
      <span class="status-pill registration"><span class="status-dot"></span>{{ t("signedIn") }}</span>
      <h2>{{ state.user.name }}</h2>
      <p class="muted">{{ state.user.email || t("noEmail") }}</p>
      <div class="profile-divider"></div>
      <div class="detail-row"><span>{{ t("playerId") }}</span><strong>#{{ state.user.id }}</strong></div>
      <div class="detail-row"><span>{{ t("joined") }}</span><strong>{{ date(state.user.created_at) }}</strong></div>
      <RouterLink v-if="!publicBuild && state.user.is_admin" class="account-security" to="/admin">
        <Icon name="shield" :size="18" />{{ t("admin") }}
      </RouterLink>
    </section>
    <div class="account-sections">
      <section v-if="state.invitations.length" class="panel community-panel">
        <h2>{{ t("invitations") }} <span class="nav-count">{{ state.invitations.length }}</span></h2>
        <div v-for="invite in state.invitations" :key="invite.id" class="community-line">
          <strong>{{ invite.team_name }}</strong>
          <button v-for="action in ['accept', 'decline']" :key="action" :disabled="busy"
            class="button button-small" :class="action === 'accept' ? 'button-primary' : 'button-secondary'"
            @click="reply(invite.id, action)">{{ t(action) }}</button>
        </div>
        <p v-if="error" class="error-message" role="alert">{{ error }}</p>
      </section>
      <section class="panel community-panel">
        <div class="community-head">
          <h2>{{ t("myTeams") }}</h2>
          <RouterLink class="button button-primary button-small" to="/teams/new">＋ {{ t("createTeam") }}</RouterLink>
        </div>
        <p v-if="!mine.length" class="muted">{{ t("teamHelp") }}</p>
        <button v-for="team in mine" :key="team.id" class="community-line" @click="state.selectedTeam = team">
          <TeamBadge :team="team" size="small" /><strong>{{ team.name }}</strong>
          <small v-if="team.captain_id === state.user.id">{{ t("captain") }}</small>
          <Icon name="chevron" :size="16" />
        </button>
      </section>
      <section class="panel community-panel">
        <div class="community-head">
          <h2>{{ t("myEvents") }}</h2>
          <RouterLink class="button button-secondary button-small" to="/competitions/new">＋ {{ t("eventCreate") }}</RouterLink>
        </div>
        <RouterLink v-for="event in organized" :key="event.id" class="community-line" :to="'/competitions/' + event.id">
          <Icon name="trophy" /><strong>{{ event.name }}</strong>
          <small>{{ t(registrationStatus(event)) }}</small><Icon name="chevron" :size="16" />
        </RouterLink>
      </section>
      <section class="panel community-panel">
        <h2>{{ t("followed") }}</h2>
        <p v-if="!followed.length" class="muted">{{ t("followHint") }}</p>
        <template v-for="item in followed" :key="(item.tag ? 'team' : 'event') + item.id">
          <button v-if="item.tag" class="community-line" @click="state.selectedTeam = item">
            <TeamBadge :team="item" size="small" /><strong>{{ item.name }}</strong>
            <small>{{ item.wins }} {{ t("won") }} · {{ item.losses }} {{ t("lost") }}</small><Icon name="chevron" :size="16" />
          </button>
          <RouterLink v-else class="community-line" :to="'/competitions/' + item.id">
            <Icon name="trophy" /><strong>{{ item.name }}</strong>
            <small>{{ t(registrationStatus(item)) }}</small><Icon name="chevron" :size="16" />
          </RouterLink>
        </template>
      </section>
    </div>
  </div>
  <section v-else class="panel guest-account">
    <div class="guest-account-art"><span class="guest-ring"></span><Icon name="user" :size="48" /></div>
    <span class="eyebrow">{{ t("ready") }}</span>
    <h2>{{ t("accountGuest") }}</h2>
    <p>{{ t("accountGuestSub") }}</p>
    <div class="guest-actions">
      <button class="button button-primary" @click="openAuth('register')">
        {{ t("register") }}<Icon name="arrow" :size="17" />
      </button>
      <button class="button button-secondary" @click="openAuth()">{{ t("login") }}</button>
    </div>
  </section>
</template>
