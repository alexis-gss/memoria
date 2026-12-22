<template>
  <button
    ref="trigger"
    v-bind="$attrs"
    type="button"
    class="form-select select-modal-trigger text-start"
    aria-haspopup="dialog"
    :aria-expanded="isOpen"
    :aria-label="`${placeholder} : ${selectedLabel}`"
    @click="open()"
    @keydown.down.prevent="open()"
    @keydown.up.prevent="open()"
  >
    <span class="d-block text-truncate">{{ selectedLabel }}</span>
  </button>
  <dialog
    ref="dialog"
    class="select-modal border-0 rounded-3 p-0"
    :aria-labelledby="titleId"
    @close="onClose()"
    @keydown.esc.stop
    @pointerdown="pressedOnBackdrop = $event.target === $event.currentTarget"
    @click.self="pressedOnBackdrop && close()"
  >
    <div
      v-if="isOpen"
      class="select-modal-content d-flex flex-column text-bg-primary p-3"
    >
      <div class="d-flex justify-content-between align-items-center mb-2">
        <p
          :id="titleId"
          class="fw-bold m-0"
        >
          {{ placeholder }}
        </p>
        <button
          type="button"
          class="btn-close btn-close-white"
          :aria-label="trans.methods.__('fo_select_close')"
          @click="close()"
        />
      </div>
      <input
        v-if="searchable"
        ref="searchInput"
        v-model="query"
        type="text"
        class="form-control text-bg-primary border-secondary mb-2"
        :placeholder="trans.methods.__('fo_select_search')"
        :aria-label="trans.methods.__('fo_select_search')"
        autocomplete="off"
        maxlength="60"
        @keydown.enter.prevent="selectFirstResult()"
        @keydown.down.prevent="focusOption(0)"
      >
      <ul
        ref="list"
        class="select-modal-list list-unstyled m-0"
        @keydown.down.prevent="moveFocus(1)"
        @keydown.up.prevent="moveFocus(-1)"
      >
        <li
          v-for="option in visibleOptions"
          :key="option.value"
        >
          <button
            type="button"
            class="btn btn-primary d-flex align-items-center gap-2 w-100 text-start border-0"
            :class="{ active: option.value === model }"
            :aria-current="option.value === model ? 'true' : undefined"
            @click="select(option.value)"
          >
            <span
              v-if="option.color"
              class="select-modal-color rounded-circle flex-shrink-0"
              :style="{ backgroundColor: option.color }"
            />
            <span class="text-break">{{ option.label }}</span>
          </button>
        </li>
      </ul>
      <p
        v-if="!visibleOptions.length"
        class="text-center my-3"
        role="status"
      >
        {{ trans.methods.__("global_no_result") }}
      </p>
      <div
        v-if="paginated && pageCount > 1"
        class="d-flex justify-content-between align-items-center pt-2 mt-2 border-top border-secondary"
      >
        <button
          type="button"
          class="btn btn-primary"
          :disabled="page <= 1"
          :aria-label="trans.methods.__('fo_select_previous')"
          @click="goToPage(page - 1)"
        >
          ‹
        </button>
        <span aria-live="polite">{{ page }} / {{ pageCount }}</span>
        <button
          type="button"
          class="btn btn-primary"
          :disabled="page >= pageCount"
          :aria-label="trans.methods.__('fo_select_next')"
          @click="goToPage(page + 1)"
        >
          ›
        </button>
      </div>
    </div>
  </dialog>
</template>

<script lang="ts" setup>
import { computed, nextTick, ref, watch } from "vue";
import trans from "./../../modules/trans";

defineOptions({
  name: "SelectModalComponent",
  inheritAttrs: false,
});

export interface SelectOption {
  value: string;
  label: string;
  color?: string;
}

const props = withDefaults(defineProps<{
  options: SelectOption[];
  placeholder: string;
  searchable?: boolean;
  paginated?: boolean;
  perPage?: number;
}>(), {
  searchable: false,
  paginated: false,
  perPage: 12,
});

const model = defineModel<string>({ default: "" });
const emit = defineEmits<{ change: [value: string] }>();

const trigger = ref<HTMLButtonElement|null>(null);
const dialog = ref<HTMLDialogElement|null>(null);
const searchInput = ref<HTMLInputElement|null>(null);
const list = ref<HTMLUListElement|null>(null);

const isOpen = ref<boolean>(false);
const query = ref<string>("");
const page = ref<number>(1);
const pressedOnBackdrop = ref<boolean>(false);

const titleId = `select-modal-${Math.random().toString(36).slice(2, 9)}`;

const normalize = (text: string): string =>
  text.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim();

const allOptions = computed<SelectOption[]>(() => [
  { value: "", label: props.placeholder },
  ...props.options,
]);

const selectedLabel = computed<string>(() =>
  props.options.find((option) => option.value === model.value)?.label ?? props.placeholder
);

const filteredOptions = computed<SelectOption[]>(() => {
  const needle = props.searchable ? normalize(query.value) : "";
  return needle
    ? props.options.filter((option) => normalize(option.label).includes(needle))
    : allOptions.value;
});

const pageCount = computed<number>(() =>
  Math.max(1, Math.ceil(filteredOptions.value.length / props.perPage))
);

const visibleOptions = computed<SelectOption[]>(() => {
  if (!props.paginated) return filteredOptions.value;
  const start = (page.value - 1) * props.perPage;
  return filteredOptions.value.slice(start, start + props.perPage);
});

watch(query, () => {
  page.value = 1;
  if (list.value) list.value.scrollTop = 0;
});

async function open(): Promise<void> {
  if (isOpen.value) return;
  query.value = "";
  const index = allOptions.value.findIndex((option) => option.value === model.value);
  page.value = Math.floor(Math.max(index, 0) / props.perPage) + 1;
  isOpen.value = true;
  await nextTick();
  dialog.value?.showModal();

  const current = list.value?.querySelector<HTMLButtonElement>("[aria-current]");
  current?.scrollIntoView({ block: "nearest" });
  if (searchInput.value && window.matchMedia("(pointer: fine)").matches) {
    searchInput.value.focus();
  } else {
    current?.focus();
  }
}

function close(): void {
  dialog.value?.close();
}

function onClose(): void {
  isOpen.value = false;
  trigger.value?.focus();
}

function select(value: string): void {
  const changed = value !== model.value;
  model.value = value;
  close();
  if (changed) emit("change", value);
}

function selectFirstResult(): void {
  const first = visibleOptions.value[0];
  if (query.value.trim() && first) select(first.value);
}

function goToPage(target: number): void {
  page.value = target;
  if (list.value) list.value.scrollTop = 0;
}

function optionButtons(): HTMLButtonElement[] {
  return Array.from(list.value?.querySelectorAll("button") ?? []);
}

function focusOption(index: number): void {
  optionButtons()[index]?.focus();
}

function moveFocus(step: number): void {
  const current = optionButtons().indexOf(document.activeElement as HTMLButtonElement);
  focusOption(current + step);
}
</script>

<style lang="scss">
.select-modal-trigger {
  min-width: 0;
  cursor: pointer;
}

.select-modal {
  overflow: hidden;
  width: min(28rem, calc(100vw - 2rem));
  background: transparent;
}

.select-modal::backdrop {
  background: rgb(0 0 0 / 60%);
}

.select-modal-content {
  max-height: min(34rem, 85vh);
}

.select-modal-list {
  min-height: 0;
  flex: 1 1 auto;
  overflow-y: auto;
  overscroll-behavior: contain;
}

.select-modal-color {
  width: 0.75rem;
  height: 0.75rem;
}
</style>
