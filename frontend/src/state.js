import { reactive, ref } from "vue";
import { locale, t } from "./i18n";

export const publicBuild = import.meta.env.PROD && import.meta.env.VITE_ARENA_PUBLIC === "true";
export const polling = publicBuild && import.meta.env.VITE_ARENA_SSE !== "true";

export const state = reactive({
  catalog: {
    games: [],
    teams: [],
    competitions: [],
    matches: [],
    standings: {},
  },
  user: null,
  loading: true,
  error: false,
  activity: 0,
  authMode: null,
  authError: "",
  discordEnabled: false,
  selectedTeam: null,
  invitations: [],
  following: { teams: [], competitions: [] },
  connected: false,
  now: Date.now(),
});

export function useAction() {
  const busy = ref(false);
  const error = ref("");
  async function run(action, onError) {
    if (busy.value) return;
    busy.value = true;
    error.value = "";
    try {
      return await action();
    } catch (e) {
      error.value = e.message;
      onError?.(e);
    } finally {
      busy.value = false;
    }
  }
  return { busy, error, run };
}

function clearSession() {
  state.user = null;
  state.selectedTeam = null;
  state.invitations = [];
  state.following = { teams: [], competitions: [] };
}

export async function api(path, options = {}) {
  const user = state.user;
  let response;
  try {
    const csrf = document.cookie
      .split("; ")
      .find((row) => row.startsWith("XSRF-TOKEN="))
      ?.slice(11);
    response = await fetch(path, {
      credentials: "include",
      ...options,
      headers: {
        Accept: "application/json",
        ...(options.body instanceof FormData ? {} : { "Content-Type": "application/json" }),
        "Accept-Language": locale.value,
        "X-Requested-With": "XMLHttpRequest",
        ...(csrf ? { "X-XSRF-TOKEN": decodeURIComponent(csrf) } : {}),
        ...options.headers,
      },
    });
  } catch {
    throw new Error(t("connectionError"));
  }
  const data =
    response.status === 204 ? null : await response.json().catch(() => null);
  if (!response.ok) {
    if (response.status === 401 && user === state.user) clearSession();
    const key = { 413: "fileTooLarge", 419: "sessionExpired", 429: "tooManyAttempts" }[response.status];
    const error = new Error(key ? t(key) : Object.values(data?.errors || {})[0]?.[0] ||
      (response.status < 500 && data?.message) || t("connectionError"));
    error.status = response.status;
    error.fields = data?.errors || {};
    throw error;
  }
  return data;
}

export async function loadCatalog(silent = false) {
  if (!silent) state.loading = true;
  try {
    const catalog = await api("/api/catalog");
    if (catalog.revision < state.catalog.revision) return;
    state.catalog = catalog;
    state.error = false;
    if (state.selectedTeam) state.selectedTeam = teamById(state.selectedTeam.id);
  } catch {
    if (!silent) state.error = true;
  } finally {
    state.loading = false;
  }
}

let communityRequest = 0;
export async function loadCommunity() {
  if (!state.user) return;
  const request = ++communityRequest;
  const user = state.user;
  try {
    const data = await api("/api/community");
    if (state.user === user && request === communityRequest) {
      if (user.id !== data.user_id) {
        clearSession();
        return loadSession();
      }
      state.invitations = data.invitations;
      state.following = data.following;
    }
  } catch {
    if (state.user === user && request === communityRequest) {
      state.connected = false;
      state.activity = -1;
    }
  }
}

export async function mutate(path, body = {}, method = "POST") {
  const result = await api(path, {
    method,
    body: body instanceof FormData ? body : JSON.stringify(body),
  });
  if (path.startsWith("/api/follows/") || path.endsWith("/decline")) await loadCommunity();
  else if (!path.endsWith("/invitations")) {
    await loadCatalog(true);
    if (path.endsWith("/accept")) await loadCommunity();
  }
  return result;
}

function updateActivity(activity, refresh = false) {
  if (!refresh && state.activity === activity) return;
  state.activity = activity;
  loadCommunity();
}

function startPolling() {
  let timer, request;
  let delay = 10000;
  async function check(refresh = false) {
    clearTimeout(timer);
    request?.abort();
    request = null;
    if (document.hidden) return;

    const controller = new AbortController();
    request = controller;
    const timeout = setTimeout(() => controller.abort(), 12000);
    try {
      const { revision, activity } = await api("/api/updates", {
        cache: "no-store", signal: controller.signal,
      });
      if (request !== controller) return;
      if (!Number.isSafeInteger(revision) || !Number.isSafeInteger(activity)) throw new Error();
      state.connected = true;
      delay = 10000;
      if (revision !== state.catalog.revision || state.error) loadCatalog(true);
      updateActivity(activity, refresh);
    } catch {
      if (request !== controller) return;
      state.connected = false;
      delay = Math.min(delay * 2, 60000);
    } finally {
      clearTimeout(timeout);
      if (request === controller && !document.hidden) timer = setTimeout(check, delay);
    }
  }
  document.addEventListener("visibilitychange", () => check(true));
  check();
}

let updatesStarted = false;
export function startLiveUpdates() {
  if (updatesStarted) return;
  updatesStarted = true;
  setInterval(() => { state.now = Date.now(); }, 1000);
  if (polling) return startPolling();
  const stream = new EventSource("/api/events");
  stream.onmessage = ({ data }) => {
    state.connected = true;
    if (Number(data) !== state.catalog.revision) loadCatalog(true);
  };
  stream.addEventListener("activity", ({ data }) => updateActivity(Number(data)));
  stream.onerror = () => { state.connected = false; };
}

export function registrationStatus(event) {
  if (event.status !== "registration" || event.demo) return event.status;
  if (state.now < Date.parse(event.registration_starts_at)) return "upcomingSignups";
  if (state.now >= Date.parse(event.registration_ends_at)) return "closedSignups";
  return "registration";
}

export async function loadSession() {
  const user = state.user;
  try {
    const data = await api("/api/user");
    if (state.user === user) {
      state.user = data.user;
      await loadCommunity();
    }
  } catch {
    if (state.user === user) clearSession();
  }
  try {
    state.discordEnabled = (await api("/api/auth/config")).discord_enabled;
  } catch {
    state.discordEnabled = false;
  }
}

export function openAuth(mode = "login") {
  state.authError = "";
  state.authMode = mode;
}

export async function logout() {
  await api("/sanctum/csrf-cookie");
  await api("/api/logout", { method: "POST" });
  clearSession();
}

export const gameById = (id) =>
  state.catalog.games.find((game) => game.id == id);
export const teamById = (id) =>
  state.catalog.teams.find((team) => team.id == id);
export const competitionById = (id) =>
  state.catalog.competitions.find((competition) => competition.id == id);
