import { createApp } from "vue";
import { createRouter, createWebHistory } from "vue-router";
import "@fontsource-variable/inter";
import "@fontsource/barlow-condensed/800-italic.css";
import App from "./App.vue";
import MatchesView from "./views/MatchesView.vue";
import HomeView from "./views/HomeView.vue";
import BrowseView from "./views/BrowseView.vue";
import CompetitionView from "./views/CompetitionView.vue";
import AccountView from "./views/AccountView.vue";
import CreateCompetition from "./views/CreateCompetition.vue";
import CreateTeam from "./views/CreateTeam.vue";
import { publicBuild } from "./state";
import "./style.css";
import "./community.css";
import "./layout.css";

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: "/", component: HomeView },
    { path: "/matches", component: MatchesView },
    {
      path: "/competitions",
      component: BrowseView,
      props: { type: "competitions" },
    },
    { path: "/teams", component: BrowseView, props: { type: "teams" } },
    { path: "/teams/new", component: CreateTeam },
    { path: "/teams/:id/edit", component: CreateTeam },
    { path: "/competitions/new", component: CreateCompetition },
    ...(publicBuild ? [] : [{ path: "/admin", component: () => import("./views/AdminView.vue") }]),
    { path: "/competitions/:id", component: CompetitionView },
    { path: "/account", component: AccountView },
    { path: "/:pathMatch(.*)*", redirect: "/" },
  ],
  scrollBehavior: () => ({ top: 0 }),
});

createApp(App).use(router).mount("#app");
