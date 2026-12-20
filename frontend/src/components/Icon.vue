<script setup>
defineProps({ name: String, size: { type: [Number, String], default: 20 } });
const paths = {
  swords: [
    "m3 3 4 1 12 12-3 3L4 7zM14 20l6-6m-2 4 3 3M14 7l3-3 4-1-1 4-3 3M8 14l-3 3 2 2 3-3m-6-2 6 6m-4-2-3 3",
  ],
  podium: ["M3 20V10h6v10M9 20V4h6v16m0-7h6v7H3"],
  add: ["M12 7v10M7 12h10M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0"],
  invite: ["M3 20v-1a5 5 0 0 1 5-5h3a5 5 0 0 1 5 5v1M13 7a3.5 3.5 0 1 1-7 0 3.5 3.5 0 1 1 7 0M19 7v6m-3-3h6"],
  megaphone: ["M3 10v5h5l12 4V5L8 10H3zm5 0v5m-3 0 2 6h3l-2-6"],
  home: ["m3 10 9-7 9 7", "M5 9v11h5v-6h4v6h5V9"],
  trophy: [
    "M8 3h8v7a4 4 0 0 1-8 0Z",
    "M8 5H4v3a4 4 0 0 0 4 4m8-7h4v3a4 4 0 0 1-4 4M12 14v6m-4 1h8",
  ],
  teams: [
    "M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2",
    "M17 4a4 4 0 0 1 0 8m5 9v-2a4 4 0 0 0-3-3.87",
    "M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0",
  ],
  user: [
    "M20 21v-2a6 6 0 0 0-6-6h-4a6 6 0 0 0-6 6v2",
    "M16 6a4 4 0 1 1-8 0 4 4 0 0 1 8 0",
  ],
  arrow: ["M4 12h16m-6-6 6 6-6 6"],
  chevron: ["m9 5 7 7-7 7"],
  search: ["M21 21l-5-5", "M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0"],
  calendar: [
    "M8 2v4m8-4v4M3 10h18",
    "M5 4h14a2 2 0 0 1 2 2v14H3V6a2 2 0 0 1 2-2Z",
  ],
  clock: ["M12 8v4l3 2", "M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0"],
  game: [
    "M7 6h10c2 0 3 2 4 6l1 5c0 2-2 3-4 1l-2-2H8l-2 2c-2 2-4 1-4-1l1-5c1-4 2-6 4-6Z",
    "M7 9v5m-2-2.5h4m7-1h.01m3 3h.01",
  ],
  bolt: ["m13 2-9 12h7l-1 8 10-12h-7Z"],
  close: ["m6 6 12 12M6 18 18 6"],
  menu: ["M4 6h16M4 12h16M4 18h16"],
  logout: ["M9 21H4V3h5m5 5 4 4-4 4m-7-4h14"],
  lock: ["M6 10h12v11H6Z", "M8 10V6a4 4 0 0 1 8 0v4m-4 5v2"],
  check: ["m5 12 4 4L19 6"],
  shield: ["m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6Z", "m8 12 3 3 5-6"],
  globe: [
    "M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0",
    "M2 12h20M12 2a20 20 0 0 1 0 20 20 20 0 0 1 0-20",
  ],
  mail: ["M3 5h18v14H3Z", "m3 5 9 7 9-7"],
  discord: [
    "M8 6 6 5 3 6 1 16l5 3 2-3m8-10 2-1 3 1 2 10-5 3-2-3M6 16c4 2 8 2 12 0M6 7c4-2 8-2 12 0",
    "M8 11v2m8-2v2",
  ],
  info: ["M12 11v6m0-10v.01", "M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0"],
};
</script>

<template>
  <svg
    :width="size"
    :height="size"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.65"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
  >
    <path v-for="(path, i) in paths[name] || paths.game" :key="i" :d="path" />
  </svg>
</template>
