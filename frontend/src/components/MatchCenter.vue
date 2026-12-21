<script setup>
import { computed, ref, watch } from "vue";
import Icon from "./Icon.vue";
import TeamBadge from "./TeamBadge.vue";
import { locale, t } from "../i18n";
import { publicBuild, state } from "../state";

const props = defineProps({ compact: Boolean });
const categories = ["Live", "Upcoming", "Finished"];
const selected = ref(null);
const query = ref("");
const eventId = ref(null);
const limit = ref(20);
const filtered = computed(() => query.value.trim() || eventId.value !== null);

const fixtures = computed(() => {
  const events = new Map(state.catalog.competitions.map(event => [event.id, event]));
  const teams = new Map(state.catalog.teams.map(team => [team.id, team]));
  const rows = [];
  for (const match of state.catalog.matches) {
    const event = events.get(match.competition_id);
    const home = teams.get(match.team_a_id);
    const away = teams.get(match.team_b_id);
    const start = Date.parse(match.scheduled_at);
    if (!event || !home || !away || !Number.isFinite(start)) continue;
    const demo = match.demo || event.demo;
    if (publicBuild && demo) continue;
    const text = [event.name, home.name, home.tag, away.name, away.tag].join(" ").toLowerCase();
    rows.push({ match, event, home, away, start, demo, text });
  }
  return rows.sort((a, b) => a.start - b.start || a.match.id - b.match.id);
});

const competitions = computed(() => {
  const events = new Map(fixtures.value.map(({ event }) => [event.id, event]));
  return [...events.values()].sort((a, b) => a.name.localeCompare(b.name, locale.value));
});

const results = computed(() => {
  const groups = { Live: [], Upcoming: [], Finished: [] };
  const search = query.value.trim().toLowerCase();
  const now = state.now;
  for (const row of fixtures.value) {
    if (eventId.value !== null && eventId.value !== row.event.id) continue;
    if (search && !row.text.includes(search)) continue;
    if (row.match.status === "finished") groups.Finished.push(row);
    else if (row.match.status === "scheduled" && row.start > now) groups.Upcoming.push(row);
    else if (row.event.status === "live") groups.Live.push(row);
  }
  groups.Live.reverse();
  groups.Finished.reverse();
  return groups;
});
const active = computed(() => selected.value || categories.find(key => results.value[key].length) || "Live");
const current = computed(() => results.value[active.value]);
const visible = computed(() => current.value.slice(0, props.compact ? 4 : limit.value));
watch([query, eventId, active], () => { limit.value = 20; });

const language = computed(() => locale.value === "pl" ? "pl-PL" : "en-GB");
const clock = computed(() => new Intl.DateTimeFormat(language.value, { hour: "2-digit", minute: "2-digit" }));
const days = computed(() => {
  const date = new Intl.DateTimeFormat(language.value, {
    weekday: "long", day: "numeric", month: "long", year: "numeric",
  });
  const grouped = {};
  for (const row of visible.value) {
    const day = date.format(row.start);
    (grouped[day] ??= []).push(row);
  }
  return grouped;
});

function reset() {
  eventId.value = null;
  query.value = "";
}
</script>

<template>
  <section class="match-center" :aria-label="t('matchesTab')">
    <div class="mc-tabs" role="group" :aria-label="t('status')">
      <button v-for="key in categories" :key="key" type="button" :aria-pressed="active === key" @click="selected = key">
        <span><i v-if="key === 'Live'" aria-hidden="true"></i>{{ t("match" + key) }}</span>
        <b>{{ results[key].length }}</b>
      </button>
    </div>

    <div class="mc-filters" role="search" :aria-label="t('matchesTab')">
      <label>
        <Icon name="search" :size="17" />
        <input v-model="query" type="search" :placeholder="t('matchFind')" :aria-label="t('matchFind')" />
      </label>
      <label>
        <Icon name="trophy" :size="16" />
        <select v-model="eventId" :aria-label="t('competitions')">
          <option :value="null">{{ t("matchAllEvents") }}</option>
          <option v-for="event in competitions" :key="event.id" :value="event.id">{{ event.name }}</option>
        </select>
        <Icon class="mc-dropdown" name="chevron" :size="14" />
      </label>
    </div>

    <div v-if="!current.length" class="mc-empty" role="status">
      <Icon :name="filtered ? 'search' : 'calendar'" :size="26" />
      <p>{{ t(filtered ? "matchEmptyFilters" : "matchEmpty" + active) }}</p>
      <button v-if="filtered" type="button" class="mc-link" @click="reset">{{ t("clearFilters") }}</button>
      <RouterLink v-else to="/competitions" class="mc-link">
        {{ t("explore") }} <Icon name="arrow" :size="15" />
      </RouterLink>
    </div>
    <template v-else>
      <p v-if="active === 'Live'" class="mc-hint">{{ t("matchLiveHint") }}</p>
      <section v-for="(rows, day) in days" :key="day" class="mc-day">
        <h3>{{ day }}</h3>
        <div class="mc-board">
          <RouterLink v-for="{ match, event, home, away, start, demo } in rows" :key="match.id"
            :to="`/competitions/${event.id}?tab=matches&match=${match.id}`" class="mc-row">
            <span class="mc-event">
              <time :datetime="match.scheduled_at">{{ clock.format(start) }}</time>
              <small :title="event.name">{{ event.name }}</small>
              <small v-if="demo" class="mc-demo">{{ t("demo") }}</small>
            </span>
            <span class="mc-pair">
              <span class="mc-side mc-home" :class="{ 'mc-won': match.status === 'finished' && match.score_a > match.score_b }">
                <span>{{ home.name }}</span><TeamBadge :team="home" size="small" aria-hidden="true" />
              </span>
              <strong class="mc-score" :class="{ 'mc-vs': match.score_a == null }">
                {{ match.score_a == null ? "VS" : `${match.score_a} : ${match.score_b}` }}
              </strong>
              <span class="mc-side" :class="{ 'mc-won': match.status === 'finished' && match.score_b > match.score_a }">
                <TeamBadge :team="away" size="small" aria-hidden="true" /><span>{{ away.name }}</span>
              </span>
            </span>
            <span class="mc-state">
              <small :class="match.status">{{ t(active === "Live" && match.status === "scheduled" ? "matchDue" : "fixture_" + match.status) }}</small>
              <Icon name="chevron" :size="17" />
            </span>
          </RouterLink>
        </div>
      </section>
      <div v-if="!compact && current.length > visible.length" class="mc-more">
        <button type="button" class="button button-secondary" @click="limit += 20">
          {{ t("matchMore") }} <Icon class="mc-dropdown" name="chevron" :size="15" />
        </button>
      </div>
    </template>
  </section>
</template>

<style scoped>
.match-center {
  container-type: inline-size;
  min-width: 0;
  color: #ecebf2;
  --mc-muted: #a7a5b7;
  --mc-soft: #c6b0fa;
  --mc-line: #2a2934;
}
.mc-tabs {
  display: flex;
  margin: 0 auto;
  background: #0c0c11;
  border: 1px solid #25242e;
  padding: 5px;
  width: fit-content;
  max-width: 100%;
  border-radius: 40px;
}
.mc-tabs button, .mc-tabs button span, .mc-link {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}
.mc-tabs button {
  border-radius: inherit;
  background: transparent;
  padding: 10px 20px;
  color: var(--mc-muted);
  text-transform: uppercase;
  letter-spacing: .045em;
  font-weight: 700;
  font-size: 11px;
  transition: color .15s, background .15s;
}
.mc-tabs button:hover { color: #fff; }
.mc-tabs button[aria-pressed=true] {
  color: #d6c3ff;
  background: #282632;
  box-shadow: inset 0 1px #ffffff18, 0 2px 6px #0005;
}
.mc-tabs i {
  background: #ef788e;
  box-shadow: 0 0 8px #f665823d;
  width: 6px;
  height: 6px;
  border-radius: 50%;
}
.mc-tabs b {
  font-variant-numeric: tabular-nums;
  font-size: 10px;
  min-width: 20px;
  padding: 3px 6px;
  border-radius: 12px;
  color: #b6b3c6;
  background: #ffffff0b;
}
.mc-tabs [aria-pressed=true] b { background: #b79afa25; color: #dac8ff; }
.mc-filters {
  display: grid;
  grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
  gap: 12px;
  max-width: 630px;
  margin: 18px auto 0;
}
.mc-filters label {
  position: relative;
  display: flex;
  align-items: center;
  border: 1px solid var(--mc-line);
  border-radius: 9px;
  background: #16161d;
  color: #9591a9;
}
.mc-filters label:focus-within { border-color: #9c79e4; }
.mc-filters svg { position: absolute; pointer-events: none; left: 14px; }
.mc-filters .mc-dropdown { left: auto; right: 14px; }
.mc-dropdown { transform: rotate(90deg); }
.mc-filters input, .mc-filters select {
  border: 0;
  outline: 0;
  appearance: none;
  font-size: 13px;
  color: #e6e3ec;
  background: transparent;
  width: 100%;
  min-width: 0;
  padding: 12px 14px 12px 40px;
  min-height: 44px;
}
.mc-filters input::placeholder { color: var(--mc-muted); }
.mc-filters select { cursor: pointer; padding-right: 36px; text-overflow: ellipsis; }
.mc-filters option { background: #1c1c24; }
.mc-hint, .mc-empty {
  color: var(--mc-muted);
  text-align: center;
  font-size: 12px;
  line-height: 1.6;
}
.mc-hint { margin-top: 12px; }
.mc-empty {
  display: grid;
  justify-items: center;
  gap: 10px;
  margin-top: 24px;
  padding: 36px 14px;
  border-radius: 12px;
  background: #15151c;
  border: 1px solid var(--mc-line);
}
.mc-empty p { font-size: 14px; color: #d1cedb; }
.mc-empty > svg { color: var(--mc-soft); }
.mc-link { color: var(--mc-soft); font-size: 13px; font-weight: 600; background: transparent; padding: 4px; }
.mc-link:hover { color: #fff; }
.mc-more { text-align: center; margin-top: 20px; }
.mc-day { margin-top: 24px; }
.mc-day h3 {
  font-weight: 600;
  font-size: 13px;
  color: #ccc8da;
  margin: 0 0 10px 3px;
}
.mc-day h3::first-letter { text-transform: uppercase; }
.mc-board { border-radius: 12px; border: 1px solid var(--mc-line); background: #17171e; overflow: hidden; }
.mc-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 2.7fr) minmax(0, 1fr);
  align-items: center;
  gap: 16px;
  min-height: 80px;
  padding: 14px 20px;
  transition: background .15s;
}
.mc-row + .mc-row { border-top: 1px solid var(--mc-line); }
.mc-row:focus-visible { outline-offset: -2px; }
.mc-row:hover, .mc-row:focus-visible { background: #211f2b; }
.mc-event { display: grid; gap: 5px; }
.mc-row small { font-size: 11px; color: var(--mc-muted); }
.mc-event time, .mc-score { font-size: 15px; font-weight: 650; font-variant-numeric: tabular-nums; }
.mc-event small { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.mc-event .mc-demo { color: #b5a2da; font-size: 10px; }
.mc-pair {
  display: grid;
  align-items: center;
  grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
  gap: 12px;
}
.mc-side, .mc-state { display: flex; align-items: center; gap: 12px; }
.mc-side { font-size: 13px; font-weight: 550; color: #d7d4e0; overflow-wrap: anywhere; }
.mc-home, .mc-state { justify-content: flex-end; text-align: right; }
.mc-won { color: #fff; font-weight: 700; }
.mc-score {
  min-width: 66px;
  text-align: center;
  white-space: nowrap;
  padding: 7px 10px;
  color: #e1d3ff;
  background: #a584f112;
  border-radius: 7px;
}
.mc-score.mc-vs { background: none; font-size: 12px; letter-spacing: .06em; color: #a69ab8; }
.mc-state svg { color: #848094; }
.mc-row:hover .mc-state svg { color: var(--mc-soft); }
.mc-state .pending { color: #eaca8c; }
.mc-state .disputed { color: #f399a9; }
@container (max-width: 750px) {
  .mc-row { padding: 12px; gap: 8px; grid-template-columns: minmax(0, 1fr) minmax(0, 3fr) minmax(0, 1fr); }
  .mc-side, .mc-pair, .mc-state { gap: 7px; }
  .mc-score { min-width: 48px; }
  .mc-tabs button { padding: 10px 14px; }
}
@container (max-width: 620px) {
  .mc-tabs button { padding: 10px; font-size: 10px; gap: 5px; }
  .mc-row { grid-template-columns: minmax(0, 1fr) auto; gap: 15px 6px; padding: 14px; }
  .mc-event { display: flex; align-items: baseline; gap: 7px; }
  .mc-event time { font-size: 12px; }
  .mc-event .mc-demo { flex-shrink: 0; }
  .mc-pair { grid-area: 2 / 1 / auto / -1; }
  .mc-side { font-size: 12px; }
  .mc-score { padding: 6px; font-size: 14px; }
  .mc-filters { gap: 8px; }
}
@container (max-width: 475px) {
  .mc-tabs { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); width: 100%; padding: 4px; }
  .mc-tabs button { flex-direction: column; font-size: clamp(9px, 2.8cqi, 11px); padding: 8px 0; letter-spacing: .01em; }
  .mc-tabs button span { gap: 4px; }
  .mc-filters { grid-template-columns: minmax(0, 1fr); margin-top: 12px; }
  .mc-day { margin-top: 18px; }
  .mc-side { flex-direction: column; text-align: center; }
  .mc-side.mc-home { flex-direction: column-reverse; }
  .mc-pair { align-items: start; }
  .mc-score { line-height: 22px; }
  .mc-row { padding: 12px 10px; }
  .mc-row small { font-size: 10px; }
}
</style>
