<script setup>
import { computed } from "vue";
import { mutate, openAuth, state, useAction } from "../state";
import { t } from "../i18n";

const props = defineProps({ type: String, id: Number });
const active = computed(() => state.following[props.type].includes(props.id));
const { busy, error, run } = useAction();

function toggle() {
  if (!state.user) {
    state.selectedTeam = null;
    return openAuth();
  }
  run(() => mutate("/api/follows/" + props.type + "/" + props.id, {}, active.value ? "DELETE" : "POST"));
}
</script>

<template>
  <div>
    <button class="button button-secondary button-small" :disabled="busy" :aria-pressed="active"
      :title="t(active ? 'unfollow' : 'follow')" @click="toggle">
      <span class="star" aria-hidden="true">{{ active ? "★" : "☆" }}</span>
      {{ t(active ? "following" : "follow") }}
    </button>
    <p v-if="error" class="field-error" role="alert">{{ error }}</p>
  </div>
</template>
