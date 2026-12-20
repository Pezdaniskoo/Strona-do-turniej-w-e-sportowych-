<script setup>
import { computed, ref, watch } from "vue";
import { api, mutate, state, teamById, useAction } from "../state";
import { date, t } from "../i18n";
import Icon from "./Icon.vue";

const props = defineProps({ match: Object, competition: Object, manager: Boolean });
const demo = computed(() => props.competition.demo || props.match.demo);
const teams = computed(() => [teamById(props.match.team_a_id), teamById(props.match.team_b_id)]);
const activeTeams = computed(() => teams.value.filter((team) => team && !team.is_blocked));
const isMember = (team) => team?.roster?.some((player) => player.id === state.user?.id);
const captain = computed(() => state.user && activeTeams.value.some((team) => team.captain_id === state.user.id));
const reporter = computed(() =>
  props.match.reported_by === state.user?.id || isMember(teamById(props.match.reported_team_id)),
);
const canDiscuss = computed(() => !demo.value && !!state.user &&
  (props.manager || activeTeams.value.some(isMember)),
);
const canApprove = computed(() => !reporter.value && (captain.value || props.manager));
const scoredAction = computed(() => {
  if (props.match.status === "scheduled" && captain.value) return "report";
  if (props.match.status === "disputed" && props.manager && !reporter.value) return "resolve";
  return null;
});

const { busy, error: resultError, run } = useAction();
const { busy: posting, error: writeError, run: post } = useAction();
const scores = ref([]);
const comments = ref([]);
const readError = ref("");
const comment = ref("");
const file = ref(null);
const path = `/api/matches/${props.match.id}`;

watch(() => props.match.status, () => {
  scores.value = [props.match.score_a, props.match.score_b];
  resultError.value = "";
}, { immediate: true });

function decide(action) {
  const [score_a, score_b] = scores.value;
  const scored = action === "report" || action === "resolve";
  if (scored && props.competition.format === "cup" && score_a === score_b) {
    resultError.value = t("fixtureNoDraw");
    return;
  }
  return run(() => mutate(`${path}/${action}`, scored ? { score_a, score_b } : {}));
}

let request = 0;
async function readComments() {
  const id = ++request;
  if (!canDiscuss.value) {
    comments.value = [];
    return;
  }
  readError.value = "";
  try {
    const data = await api(`${path}/comments`);
    if (request === id) comments.value = data.comments;
  } catch (issue) {
    if (request === id) readError.value = issue.message;
  }
}
watch([canDiscuss, () => state.catalog.revision], readComments, { immediate: true });

async function postComment() {
  if (!comment.value.trim()) return;
  const attachment = file.value.files[0];
  if (attachment && (attachment.size > 2 * 1024 * 1024 || !["image/png", "image/jpeg"].includes(attachment.type))) {
    writeError.value = t("fixtureFileError");
    return;
  }
  const data = new FormData();
  data.set("body", comment.value.trim());
  if (attachment) data.set("attachment", attachment);
  const revision = state.catalog.revision;
  await mutate(`${path}/comments`, data);
  comment.value = "";
  if (file.value) file.value.value = "";
  if (state.catalog.revision === revision) await readComments();
}
</script>

<template>
  <div class="fixture-details">
    <p v-if="demo">{{ t("eventReadOnly") }}</p>
    <template v-else>
      <p v-if="match.reported_team_id && match.status !== 'finished'">
        {{ t("fixtureReportedBy") }} · <b>{{ teamById(match.reported_team_id)?.name }}</b>
      </p>
      <p aria-live="polite">{{ t(`fixtureHint_${match.status}`) }}</p>
      <form v-if="scoredAction" class="event-actions" @submit.prevent="decide(scoredAction)">
        <div class="event-pair">
          <label v-for="(team, index) in teams" :key="team.id" class="form-field">
            {{ team.name }}
            <input v-model.number="scores[index]" :name="index ? 'score_b' : 'score_a'"
              type="number" min="0" max="999" inputmode="numeric" required :disabled="busy" />
          </label>
        </div>
        <button class="button button-primary" :disabled="busy">{{ t(scoredAction === "report" ? "fixtureReport" : "fixtureResolve") }}</button>
      </form>
      <div v-if="match.status === 'pending' && canApprove" class="event-actions">
        <button class="button button-primary" :disabled="busy" @click="decide('approve')">
          <Icon name="check" :size="16" />{{ t("fixtureApprove") }}
        </button>
        <button v-if="captain" class="button button-secondary" :disabled="busy" @click="decide('dispute')">{{ t("fixtureDispute") }}</button>
      </div>
      <div v-if="resultError" class="error-message" role="alert">{{ resultError }}</div>
      <section v-if="canDiscuss" class="fixture-comments">
        <h3><Icon name="lock" :size="16" /> {{ t("fixtureDiscussion") }}</h3>
        <p>{{ t("fixturePrivacy") }}</p>
        <div v-if="readError" class="error-message" role="alert">
          {{ readError }} <button class="text-link" @click="readComments">{{ t("retry") }}</button>
        </div>
        <article v-for="item in comments" :key="item.id">
          <strong>{{ item.author }}</strong> · <time :datetime="item.created_at">{{ date(item.created_at, true) }}</time>
          <p>{{ item.body }}</p>
          <a v-if="item.attachment_url" class="text-link" :href="`${path}/comments/${item.id}/attachment`" target="_blank" rel="noopener noreferrer">
            {{ t("fixtureOpenFile") }} <Icon name="arrow" :size="14" />
          </a>
        </article>
        <form @submit.prevent="post(postComment)">
          <label class="form-field">
            {{ t("fixtureComment") }}
            <textarea v-model="comment" name="body" maxlength="2000" rows="2" required :disabled="posting"></textarea>
          </label>
          <div class="event-actions">
            <label class="form-field">
              {{ t("fixtureFileHint") }}
              <input ref="file" type="file" name="attachment" accept="image/png,image/jpeg" :disabled="posting" />
            </label>
            <button class="button button-secondary" :disabled="posting || !comment.trim()">{{ t("fixtureSend") }}</button>
          </div>
          <p v-if="writeError" class="error-message" role="alert">{{ writeError }}</p>
        </form>
      </section>
    </template>
  </div>
</template>
