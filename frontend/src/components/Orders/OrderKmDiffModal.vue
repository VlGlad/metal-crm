<template>
  <Teleport to="body">
    <div v-if="open" class="km-modal-overlay" @click.self="$emit('close')">
      <div class="km-modal" role="dialog" aria-modal="true" aria-label="История изменений КМ">
        <header class="modal-header">
          <div>
            <h2>История изменений КМ</h2>
            <p v-if="detail" class="modal-meta">
              <strong>{{ actionLabel(detail.action) }}</strong>
              <template v-if="detail.kmTitle"> · {{ detail.kmTitle }}</template>
              · {{ formatDateTime(detail.createdAt) }}
              · {{ detail.actor || 'Автор не указан' }}
            </p>
          </div>
          <button type="button" class="close-btn" aria-label="Закрыть" @click="$emit('close')">×</button>
        </header>

        <div class="modal-body" :class="{ 'with-sidebar': showList }">
          <aside v-if="showList" class="revisions-list">
            <h3>События КМ</h3>
            <p v-if="listLoading" class="muted">Загрузка...</p>
            <p v-else-if="!revisions.length" class="muted">Изменений КМ пока нет.</p>
            <button
              v-for="item in revisions"
              :key="item.id"
              type="button"
              class="revision-item"
              :class="{ active: item.id === activeLogId }"
              @click="selectRevision(item.id)"
            >
              <strong>{{ actionLabel(item.action) }}</strong>
              <small>{{ formatDateTime(item.createdAt) }}</small>
              <span>{{ item.actor || 'Не указан' }}</span>
              <span class="rev-summary">{{ formatSummary(item.summary) }}</span>
            </button>
          </aside>

          <section class="diff-content">
            <p v-if="loading" class="muted">Загрузка деталей изменений...</p>
            <p v-else-if="error" class="error-text">{{ error }}</p>
            <p v-else-if="!detail" class="muted">Выберите запись истории для просмотра.</p>

            <template v-else>
              <div class="summary-pills">
                <span v-if="detail.titleChange" class="pill pill-updated">
                  Название изменено
                </span>
                <span v-if="detail.summary?.added" class="pill pill-added">
                  Добавлено строк: {{ detail.summary.added }}
                </span>
                <span v-if="detail.summary?.updated" class="pill pill-updated">
                  Изменено строк: {{ detail.summary.updated }}
                </span>
                <span v-if="detail.summary?.removed" class="pill pill-removed">
                  Удалено строк: {{ detail.summary.removed }}
                </span>
              </div>

              <div v-if="detail.titleChange" class="diff-block">
                <h3>Название КМ</h3>
                <div class="row-card">
                  <table class="diff-table">
                    <thead>
                      <tr>
                        <th>Поле</th>
                        <th>Было</th>
                        <th>Стало</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr>
                        <td><strong>Название КМ</strong></td>
                        <td class="val-old">{{ detail.titleChange.oldValue }}</td>
                        <td class="val-new">{{ detail.titleChange.newValue }}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>

              <div v-if="detail.updated?.length" class="diff-block">
                <h3>Изменённые строки</h3>
                <div v-for="(row, idx) in detail.updated" :key="'u-' + idx" class="row-card">
                  <div class="row-title">Строка №{{ row.rowNumber }} — {{ row.partLabel }}</div>
                  <table class="diff-table">
                    <thead>
                      <tr>
                        <th>Поле</th>
                        <th>Было</th>
                        <th>Стало</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="ch in row.changes" :key="ch.field">
                        <td><strong>{{ ch.label }}</strong></td>
                        <td class="val-old">{{ ch.oldValue }}</td>
                        <td class="val-new">{{ ch.newValue }}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>

              <div v-for="block in rowBlocks" :key="block.key" class="diff-block">
                <h3>{{ block.title }}</h3>
                <div v-for="(row, idx) in block.rows" :key="block.key + '-' + idx" class="row-card" :class="block.cardClass">
                  <div class="row-title">Строка №{{ row.rowNumber }} — {{ row.partLabel }}</div>
                  <table class="diff-table">
                    <thead>
                      <tr>
                        <th>Поле</th>
                        <th>Было</th>
                        <th>Стало</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr>
                        <td><strong>Тип профиля</strong></td>
                        <td class="val-old">{{ block.isAdded ? '—' : row.partLabel }}</td>
                        <td class="val-new">{{ block.isAdded ? row.partLabel : '—' }}</td>
                      </tr>
                      <tr v-for="f in row.fields" :key="f.field">
                        <td><strong>{{ f.label }}</strong></td>
                        <td class="val-old">{{ block.isAdded ? '—' : f.value }}</td>
                        <td class="val-new">{{ block.isAdded ? f.value : '—' }}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </template>
          </section>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { getOrderKmChangeDetail, getOrderKmChanges } from '../../services/Orders/order-km.service.js'

const props = defineProps({
  open: { type: Boolean, default: false },
  orderId: { type: Number, default: null },
  kmId: { type: Number, default: null },
  logId: { type: Number, default: null }
})

const emit = defineEmits(['close'])

const revisions = ref([])
const listLoading = ref(false)
const activeLogId = ref(null)
const detail = ref(null)
const loading = ref(false)
const error = ref('')

const showList = computed(() => !props.logId)

const rowBlocks = computed(() => {
  if (!detail.value) return []
  const blocks = []
  if (detail.value.added?.length) {
    blocks.push({ key: 'added', title: 'Добавленные строки', cardClass: 'card-added', isAdded: true, rows: detail.value.added })
  }
  if (detail.value.removed?.length) {
    blocks.push({ key: 'removed', title: 'Удалённые строки', cardClass: 'card-removed', isAdded: false, rows: detail.value.removed })
  }
  return blocks
})

function onKeyDown(event) {
  if (event.key === 'Escape' && props.open) {
    emit('close')
  }
}

watch(
  () => [props.open, props.orderId, props.kmId, props.logId],
  async ([isOpen, orderId, kmId, logId]) => {
    if (isOpen) {
      window.addEventListener('keydown', onKeyDown)
      error.value = ''
      detail.value = null
      revisions.value = []
      activeLogId.value = logId || null

      if (!orderId) return

      if (logId) {
        await loadDetail(orderId, logId)
      } else if (kmId) {
        await loadList(orderId, kmId)
      }
    } else {
      window.removeEventListener('keydown', onKeyDown)
    }
  },
  { immediate: true }
)

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKeyDown)
})

async function loadList(orderId, kmId) {
  listLoading.value = true
  try {
    const data = await getOrderKmChanges(orderId, kmId)
    revisions.value = Array.isArray(data?.changes) ? data.changes : []
  } catch (e) {
    error.value = e?.response?.data?.message || 'Не удалось загрузить историю КМ.'
    return
  } finally {
    listLoading.value = false
  }

  if (revisions.value.length) {
    await selectRevision(revisions.value[0].id)
  }
}

async function selectRevision(logId) {
  activeLogId.value = logId
  await loadDetail(props.orderId, logId)
}

async function loadDetail(orderId, logId) {
  loading.value = true
  error.value = ''
  try {
    detail.value = await getOrderKmChangeDetail(orderId, logId)
  } catch (e) {
    detail.value = null
    error.value = e?.response?.data?.message || 'Не удалось загрузить детали изменения.'
  } finally {
    loading.value = false
  }
}

function actionLabel(action) {
  return {
    create: 'Создание КМ',
    update: 'Изменение КМ',
    delete: 'Удаление КМ'
  }[action] || action
}

function formatSummary(summary) {
  if (!summary) return ''
  const parts = []
  if (summary.titleChanged) parts.push('название')
  if (summary.added) parts.push(`+${summary.added}`)
  if (summary.updated) parts.push(`~${summary.updated}`)
  if (summary.removed) parts.push(`-${summary.removed}`)
  return parts.join(' / ')
}

function formatDateTime(value) {
  return value ? new Date(value).toLocaleString('ru-RU') : '—'
}
</script>

<style scoped>
.km-modal-overlay {
  position: fixed;
  inset: 0;
  z-index: 1500;
  background: rgba(15, 23, 42, 0.5);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
}

.km-modal {
  width: min(1040px, 100%);
  max-height: 88vh;
  display: flex;
  flex-direction: column;
  border-radius: 18px;
  background: #ffffff;
  color: #17202a;
  box-shadow: 0 24px 60px rgba(15, 23, 42, 0.28);
  overflow: hidden;
}

.modal-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16px;
  padding: 18px 22px;
  border-bottom: 1px solid #e1e7ef;
}

.modal-header h2 {
  margin: 0 0 4px;
  font-size: 20px;
}

.modal-meta {
  margin: 0;
  font-size: 13px;
  color: #607080;
}

.close-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  width: 34px;
  height: 34px;
  padding: 0;
  border: 1px solid #e1e7ef;
  border-radius: 10px;
  background: #f8fafc;
  color: #17202a;
  font-size: 20px;
  line-height: 1;
  cursor: pointer;
}

.close-btn:hover {
  background: #eef4ff;
}

.modal-body {
  flex: 1;
  min-height: 0;
  overflow: auto;
  padding: 18px 22px;
}

.modal-body.with-sidebar {
  display: grid;
  grid-template-columns: 260px minmax(0, 1fr);
  gap: 18px;
  padding: 0;
  overflow: hidden;
}

.revisions-list {
  overflow-y: auto;
  padding: 16px;
  border-right: 1px solid #e1e7ef;
  background: #f8fafc;
  display: grid;
  gap: 8px;
  align-content: start;
}

.revisions-list h3 {
  margin: 0 0 6px;
  font-size: 14px;
  color: #526170;
}

.revision-item {
  display: grid;
  gap: 3px;
  padding: 10px 12px;
  border: 1px solid #e1e7ef;
  border-radius: 10px;
  background: #ffffff;
  color: inherit;
  text-align: left;
  font-size: 13px;
  cursor: pointer;
}

.revision-item.active {
  border-color: #2f80ed;
  background: #eef4ff;
}

.revision-item small {
  color: #607080;
}

.rev-summary {
  font-size: 12px;
  font-weight: 700;
  color: #1f63b6;
}

.modal-body.with-sidebar .diff-content {
  overflow-y: auto;
  padding: 18px 22px;
}

.summary-pills {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 16px;
}

.pill {
  padding: 4px 10px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 700;
}

.pill-added { background: #eaf8ef; color: #16703b; }
.pill-updated { background: #eef4ff; color: #1f63b6; }
.pill-removed { background: #fff0f0; color: #b42318; }

.diff-block {
  margin-bottom: 18px;
}

.diff-block h3 {
  margin: 0 0 10px;
  font-size: 15px;
}

.row-card {
  margin-bottom: 12px;
  border: 1px solid #e1e7ef;
  border-radius: 12px;
  overflow: hidden;
  background: #ffffff;
}

.card-added { border-color: #b7e4c7; }
.card-removed { border-color: #f5c2c7; }

.row-title {
  padding: 9px 12px;
  background: #f8fafc;
  border-bottom: 1px solid #e1e7ef;
  font-weight: 700;
  font-size: 13px;
}

.diff-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
}

.diff-table th,
.diff-table td {
  padding: 7px 12px;
  border-bottom: 1px solid #eef2f6;
  text-align: left;
  vertical-align: top;
}

.diff-table th {
  background: #fbfcfe;
  color: #526170;
  font-size: 12px;
}

.diff-table tbody tr:last-child td {
  border-bottom: none;
}

.val-old {
  background: #fff5f5;
  color: #9b1c1c;
}

.val-new {
  background: #f0fdf4;
  color: #166534;
}

.muted { color: #607080; font-size: 14px; }
.error-text { color: #b42318; font-size: 14px; font-weight: 600; }

@media (max-width: 780px) {
  .modal-body.with-sidebar {
    grid-template-columns: 1fr;
    overflow: auto;
  }
  .revisions-list {
    border-right: none;
    border-bottom: 1px solid #e1e7ef;
  }
}
</style>
