<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import Icon from "./components/Icon.vue";
import AuthModal from "./components/AuthModal.vue";
import TeamModal from "./components/TeamModal.vue";
import { locale, setLocale, t } from "./i18n";
import { state, competitionById, loadCatalog, loadSession, openAuth, logout, startLiveUpdates, publicBuild, polling } from "./state";

const route = useRoute();
const router = useRouter();
const mobileMenu = ref(false);
const search = ref(String(route.query.q || ""));
const logoutError = ref("");
const groups = computed(() => [
  { links: [{ to: "/", key: "overview", icon: "home" }] },
  { title: "competitionGroup", links: [
    { to: "/competitions?format=cup", key: "browseCups", icon: "trophy" },
    { to: "/competitions?format=league", key: "browseLeagues", icon: "podium" },
    { to: "/matches", key: "matchesTab", icon: "swords" },
  ] },
  { title: "communityGroup", links: [
    { to: "/teams", key: "teams", icon: "teams", count: state.catalog.teams.length },
    { to: "/account", key: "account", icon: "user", count: state.invitations.length || null },
    ...(!publicBuild && state.user?.is_admin ? [{ to: "/admin", key: "admin", icon: "shield" }] : []),
  ] },
  { title: "organizeGroup", links: [
    { to: "/competitions/new", key: "eventCreate", icon: "add" },
    { to: "/teams/new", key: "createTeam", icon: "invite" },
  ] },
]);
const activePath = computed(() => {
  if (route.path === "/competitions/new") return route.path;
  const format = route.params.id ? competitionById(route.params.id)?.format : route.query.format;
  if (route.path.startsWith("/competitions") && format) return "/competitions?format=" + format;
  if (route.path.endsWith("/edit")) return "/teams";
  return route.path;
});
const initials = computed(() => state.user?.name?.slice(0, 2).toUpperCase());

watch(
  () => route.fullPath,
  () => {
    mobileMenu.value = false;
    search.value = String(route.query.q || "");
  },
);
watch(
  () => !!(state.authMode || state.selectedTeam),
  (open) => {
    document.body.style.overflow = open ? "hidden" : "";
  },
);

function searchCompetitions() {
  router.push({
    path: "/competitions",
    query: search.value.trim() ? { q: search.value.trim() } : {},
  });
}
async function signOut() {
  logoutError.value = "";
  try {
    await logout();
    router.push("/");
  } catch (error) {
    logoutError.value = error.message;
  }
}

onMounted(async () => {
  await loadSession();
  await loadCatalog();
  startLiveUpdates();
  const error = route.query.auth_error;
  if (error) {
    const keys = {
      discord_disabled: "discordUnavailable",
      discord_cancelled: "discordCancelled",
      cancelled: "discordCancelled",
      email_in_use: "emailConflict",
      email_conflict: "emailConflict",
      account_blocked: "accountBlocked",
    };
    openAuth();
    state.authError = t(keys[error] || "discordFailed");
    router.replace({ path: route.path });
  } else if (route.query.auth === "discord") {
    router.replace("/account");
  }
});
</script>

<template>
  <div class="app-shell" @keydown.esc="mobileMenu = false">
    <div v-if="mobileMenu" class="sidebar-backdrop" @click="mobileMenu = false"></div>
    <aside id="navigation" class="sidebar" :class="{ open: mobileMenu }">
      <div class="brand-row">
        <RouterLink to="/" class="brand" aria-label="Arena" @click="mobileMenu = false">
          <svg width="40" height="36" viewBox="0 0 42 36" fill="currentColor" aria-hidden="true">
            <path d="M1 33 19 2h7L8 33zM13 33l14-24 14 24h-9l-5-9-5 9z" />
          </svg>
          ARENA<span>.</span>
        </RouterLink>
        <button class="icon-button mobile-menu-button" :aria-label="t('close')" @click="mobileMenu = false">
          <Icon name="close" />
        </button>
      </div>
      <nav class="main-nav" :aria-label="t('navigation')">
        <div v-for="group in groups" :key="group.title || 'home'" class="nav-group">
          <p v-if="group.title" class="nav-label">{{ t(group.title) }}</p>
          <RouterLink v-for="link in group.links" :key="link.key" :to="link.to" custom v-slot="{ href, navigate }">
            <a :href="href" :aria-current="activePath === link.to ? 'page' : undefined"
              @click="mobileMenu = false; navigate($event)">
              <Icon :name="link.icon" :size="21" />{{ t(link.key) }}
              <span v-if="link.count != null" class="nav-count">{{ link.count }}</span>
            </a>
          </RouterLink>
        </div>
      </nav>
      <div class="sidebar-season">
        <span class="status-dot" :class="{ offline: !state.connected }"></span>
        {{ t(!state.connected ? "connecting" : polling ? "polling" : "connected") }}
      </div>
    </aside>

    <div class="workspace">
      <header class="topbar">
        <button class="icon-button mobile-menu-button" :aria-label="t('menu')" aria-controls="navigation"
          :aria-expanded="mobileMenu" @click="mobileMenu = !mobileMenu">
          <Icon name="menu" :size="23" />
        </button>
        <RouterLink class="mobile-brand" to="/">ARENA<span>.</span></RouterLink>
        <form class="global-search" role="search" @submit.prevent="searchCompetitions">
          <Icon name="search" :size="18" />
          <input v-model="search" type="search" :placeholder="t('search')" :aria-label="t('search')" />
        </form>
        <div class="topbar-actions">
          <div class="language-switch" role="group" :aria-label="t('language')">
            <button v-for="lang in ['pl', 'en']" :key="lang" :aria-pressed="locale === lang"
              @click="setLocale(lang)">{{ lang.toUpperCase() }}</button>
          </div>
          <template v-if="state.user">
            <RouterLink to="/account" class="user-button" :aria-label="t('account')">
              <span class="user-avatar">{{ initials }}</span>
              <span class="user-name">{{ state.user.name }}</span>
            </RouterLink>
            <button class="icon-button" :aria-label="t('logout')" @click="signOut">
              <Icon name="logout" :size="18" />
            </button>
          </template>
          <template v-else>
            <button class="button button-small login-action" @click="openAuth()">
              <Icon name="user" :size="17" />{{ t("login") }}
            </button>
            <button class="button button-primary button-small signup-action" @click="openAuth('register')">
              {{ t("signupAction") }}
            </button>
          </template>
        </div>
      </header>
      <main id="main-content" class="page-content">
        <div v-if="logoutError" class="error-message" role="alert">
          {{ logoutError }}
        </div>
        <div v-if="state.loading" class="loading-state" role="status">
          <span class="spinner"></span>{{ t("loading") }}
        </div>
        <div v-else-if="state.error" class="empty-state">
          <Icon name="globe" :size="36" />
          <h2>{{ t("loadError") }}</h2>
          <button class="button button-primary" @click="loadCatalog()">
            {{ t("retry") }}
          </button>
        </div>
        <RouterView v-else :key="state.user?.id" />
      </main>
      <footer class="page-footer">
        <strong class="footer-brand">ARENA<span>.</span></strong>
        <p>{{ t("riotNotice") }} <a href="https://www.riotgames.com/en/legal" target="_blank" rel="noopener noreferrer">Legal Jibber Jabber</a>. {{ t("riotDisclaimer") }}</p>
        <span class="footer-demo">{{ t(publicBuild ? "publicSeason" : "localSeason") }} · 2026</span>
      </footer>
    </div>
    <AuthModal v-if="state.authMode" />
    <TeamModal v-if="state.selectedTeam" />
  </div>
</template>
