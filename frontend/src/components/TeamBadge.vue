<script setup>
import { computed } from "vue";
const props = defineProps({ team: Object, size: { type: String, default: "" } });
const logo = computed(() => {
  const url = props.team?.logo_url;
  if (url?.startsWith("blob:")) return url.startsWith(`blob:${location.origin}/`) ? url : null;
  return /^\/api\/teams\/-?\d+\/logo(?:\?v=\d+)?$/.test(url) ? url : null;
});
</script>

<template>
  <span
    class="team-badge"
    :class="size"
    :style="{ '--team-color': team?.color || '#8b5cf6' }"
  >
    <img v-if="logo" :src="logo" loading="lazy" alt="" />
    <span v-else>{{ team?.initials || team?.tag?.slice(0, 1) || "?" }}</span>
  </span>
</template>
