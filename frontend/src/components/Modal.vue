<script setup>
import { onBeforeUnmount, onMounted, ref } from "vue";
import { t } from "../i18n";
import Icon from "./Icon.vue";

defineProps({ panel: String, busy: Boolean, label: { type: String, default: "close" } });
defineEmits(["close"]);
const dialog = ref(null);
onMounted(() => dialog.value.showModal());
onBeforeUnmount(() => dialog.value.close());
</script>

<template>
  <dialog ref="dialog" class="modal-backdrop" @cancel.prevent="!busy && $emit('close')"
    @mousedown.self="!busy && $emit('close')">
    <section :class="panel">
      <button class="icon-button modal-close" :aria-label="t(label)" :disabled="busy" @click="$emit('close')">
        <Icon name="close" />
      </button>
      <slot />
    </section>
  </dialog>
</template>
