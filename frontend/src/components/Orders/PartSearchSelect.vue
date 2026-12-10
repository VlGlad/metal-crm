<template>
  <div ref="rootRef" class="part-select" :class="{ invalid: invalid && !modelValue }">
    <div v-if="disabled" class="readonly-value">
      {{ selectedLabel || 'Не указано' }}
    </div>

    <div v-else class="input-wrap">
      <input
        ref="inputRef"
        v-model="query"
        type="text"
        class="part-input"
        placeholder="Поиск детали..."
        autocomplete="off"
        @focus="openDropdown"
        @input="onInput"
        @keydown.down.prevent="moveHighlight(1)"
        @keydown.up.prevent="moveHighlight(-1)"
        @keydown.enter.prevent="selectHighlighted"
        @keydown.esc.prevent="closeDropdown"
        @blur="onBlur"
      />
      <button
        v-if="modelValue || query"
        type="button"
        class="clear-btn"
        title="Очистить"
        @mousedown.prevent="clearSelection"
      >
        ×
      </button>
    </div>

    <Teleport to="body">
      <div
        v-if="open && !disabled"
        class="part-dropdown"
        :style="dropdownStyle"
        @mousedown.prevent
      >
        <div v-if="!filteredParts.length" class="dropdown-empty">
          Детали не найдены. Выберите деталь из справочника.
        </div>
        <button
          v-for="(part, idx) in filteredParts"
          :key="part.id"
          type="button"
          class="dropdown-item"
          :class="{ active: idx === highlightedIndex, selected: part.id === modelValue }"
          @click="selectPart(part)"
          @mouseenter="highlightedIndex = idx"
        >
          <strong>{{ part.markPosition }}</strong>
          <span>{{ part.name }}</span>
        </button>
      </div>
    </Teleport>
  </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'

const props = defineProps({
  modelValue: { type: Number, default: null },
  parts: { type: Array, default: () => [] },
  disabled: { type: Boolean, default: false },
  invalid: { type: Boolean, default: false }
})

const emit = defineEmits(['update:modelValue'])

const rootRef = ref(null)
const inputRef = ref(null)
const open = ref(false)
const query = ref('')
const highlightedIndex = ref(0)
const dropdownStyle = ref({})

function formatLabel(part) {
  if (!part) return ''
  return part.label || part.markPosition || part.name || ''
}

const selectedPart = computed(() => props.parts.find(part => part.id === props.modelValue) || null)
const selectedLabel = computed(() => formatLabel(selectedPart.value))

watch(
  [selectedPart, () => props.modelValue],
  () => {
    if (!open.value) {
      query.value = selectedLabel.value
    }
  },
  { immediate: true }
)

const filteredParts = computed(() => {
  const q = query.value.trim().toLowerCase()
  const list = !q
    ? props.parts
    : props.parts.filter(part => formatLabel(part).toLowerCase().includes(q))
  return list.slice(0, 60)
})

function updatePosition() {
  const el = rootRef.value
  if (!el) return
  const rect = el.getBoundingClientRect()
  const spaceBelow = window.innerHeight - rect.bottom
  const maxHeight = 260
  const showAbove = spaceBelow < 180 && rect.top > spaceBelow

  dropdownStyle.value = {
    position: 'fixed',
    left: `${Math.max(8, rect.left)}px`,
    width: `${Math.max(rect.width, 280)}px`,
    top: showAbove ? 'auto' : `${rect.bottom + 4}px`,
    bottom: showAbove ? `${window.innerHeight - rect.top + 4}px` : 'auto',
    maxHeight: `${maxHeight}px`
  }
}

function openDropdown() {
  if (props.disabled) return
  open.value = true
  highlightedIndex.value = 0
  nextTick(updatePosition)
  window.addEventListener('scroll', updatePosition, true)
  window.addEventListener('resize', updatePosition)
}

function closeDropdown() {
  open.value = false
  window.removeEventListener('scroll', updatePosition, true)
  window.removeEventListener('resize', updatePosition)
  query.value = selectedLabel.value
}

function onInput() {
  if (!open.value) {
    openDropdown()
  }
  highlightedIndex.value = 0
  if (props.modelValue !== null && query.value.trim() !== selectedLabel.value) {
    emit('update:modelValue', null)
  }
  nextTick(updatePosition)
}

function onBlur() {
  window.setTimeout(() => {
    if (open.value) {
      closeDropdown()
    }
  }, 120)
}

function moveHighlight(step) {
  if (!open.value) {
    openDropdown()
    return
  }
  const len = filteredParts.value.length
  if (!len) return
  highlightedIndex.value = (highlightedIndex.value + step + len) % len
}

function selectHighlighted() {
  const part = filteredParts.value[highlightedIndex.value]
  if (part) {
    selectPart(part)
  }
}

function selectPart(part) {
  emit('update:modelValue', part.id)
  query.value = formatLabel(part)
  closeDropdown()
}

function clearSelection() {
  emit('update:modelValue', null)
  query.value = ''
  if (inputRef.value) {
    inputRef.value.focus()
  }
}

onBeforeUnmount(() => {
  window.removeEventListener('scroll', updatePosition, true)
  window.removeEventListener('resize', updatePosition)
})
</script>

<style scoped>
.part-select {
  position: relative;
  min-width: 220px;
}

.input-wrap {
  position: relative;
  display: flex;
  align-items: center;
}

.part-input {
  width: 100%;
  padding: 7px 26px 7px 9px;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  background: #ffffff;
  color: #17202a;
  font-size: 13px;
}

.part-input:focus {
  outline: none;
  border-color: #2f80ed;
  box-shadow: 0 0 0 2px rgba(47, 128, 237, 0.15);
}

.part-select.invalid .part-input {
  border-color: #d92d20;
  background: #fff5f5;
}

.clear-btn {
  position: absolute;
  right: 4px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 20px;
  height: 20px;
  padding: 0;
  border: none;
  border-radius: 50%;
  background: transparent;
  color: #64748b;
  font-size: 15px;
  line-height: 1;
  cursor: pointer;
}

.clear-btn:hover {
  background: #f1f5f9;
  color: #17202a;
}

.readonly-value {
  padding: 6px 4px;
  font-size: 13px;
  font-weight: 600;
  color: #17202a;
}
</style>

<style>
.part-dropdown {
  z-index: 2000;
  overflow-y: auto;
  border: 1px solid #cbd5e1;
  border-radius: 10px;
  background: #ffffff;
  box-shadow: 0 12px 28px rgba(15, 23, 42, 0.16);
  padding: 4px;
}

.part-dropdown .dropdown-empty {
  padding: 10px 12px;
  font-size: 13px;
  color: #64748b;
}

.part-dropdown .dropdown-item {
  display: flex;
  align-items: baseline;
  gap: 8px;
  width: 100%;
  padding: 8px 10px;
  border: none;
  border-radius: 7px;
  background: transparent;
  color: #17202a;
  font-size: 13px;
  text-align: left;
  cursor: pointer;
}

.part-dropdown .dropdown-item strong {
  flex: 0 0 auto;
  color: #1f63b6;
}

.part-dropdown .dropdown-item span {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.part-dropdown .dropdown-item.active,
.part-dropdown .dropdown-item:hover {
  background: #eef4ff;
}

.part-dropdown .dropdown-item.selected {
  background: #dbeafe;
}
</style>
