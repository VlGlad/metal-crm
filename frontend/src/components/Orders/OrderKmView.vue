<template>
  <main class="km-page">
    <header class="km-header">
      <div>
        <h1>Конструктор КМ</h1>
        <p v-if="order" class="subtitle">
          Заказ <strong>{{ order.number || `№${order.id}` }}</strong> · {{ order.name }}
        </p>
      </div>

      <div class="header-actions">
        <button
          v-if="exists && currentKmId"
          class="secondary"
          type="button"
          @click="historyModalOpen = true"
        >
          История изменений КМ
        </button>

        <button
          v-if="kmFile"
          class="secondary"
          type="button"
          @click="downloadPdf"
        >
          Скачать PDF
        </button>

        <RouterLink
          v-if="workflow"
          class="workflow-pill"
          :to="{ name: 'document-workflows', query: { id: workflow.id } }"
        >
          Документооборот: {{ approvalStatusLabel(workflow.status) }}
        </RouterLink>

        <button
          v-if="canEdit && exists"
          class="danger"
          type="button"
          :disabled="saving || deleting || !canDelete"
          :title="deleteDisabledReason || 'Удалить КМ целиком'"
          @click="handleDelete"
        >
          {{ deleting ? 'Удаление...' : 'Удалить КМ' }}
        </button>
      </div>
    </header>

    <nav v-if="kmTabs.length || canEdit" class="km-tabs" aria-label="Документы КМ заказа">
      <RouterLink
        v-for="tab in kmTabs"
        :key="tab.id"
        class="km-tab"
        :class="{ active: pendingTab !== null ? pendingTab === tab.id : (!isNewMode && tab.id === currentKmId) }"
        :to="{ name: 'order-km', params: { id: orderId, kmId: tab.id } }"
        @click="beginTabSwitch(tab.id, $event)"
      >
        <span class="tab-title">{{ tab.title }}</span>
        <i v-if="tab.workflowStatus" :class="['tab-dot', `dot-${tab.workflowStatus}`]" :title="approvalStatusLabel(tab.workflowStatus)"></i>
      </RouterLink>

      <RouterLink
        v-if="canEdit"
        class="km-tab km-tab-new"
        :class="{ active: pendingTab !== null ? pendingTab === 'new' : isNewMode }"
        :to="{ name: 'order-km-new', params: { id: orderId } }"
        @click="beginTabSwitch('new', $event)"
      >
        + Новый КМ
      </RouterLink>
    </nav>

    <div class="alert-slot">
      <BaseAlert v-if="error" type="error" :message="error" />
      <BaseAlert v-else-if="success" type="success" :message="success" />
      <div v-else-if="saving" class="alert-saving">Сохранение КМ и генерация PDF...</div>
    </div>

    <div v-if="loading" class="card loading-box">
      Загрузка конструктора КМ...
    </div>

    <template v-else>
      <div v-if="canEdit && willResetApproval" class="notice notice-warning">
        <strong>Внимание:</strong> документ КМ сейчас находится в статусе
        «{{ approvalStatusLabel(workflow.status) }}». При сохранении изменений (включая смену названия)
        PDF-файл будет заменён на новый, а согласование в документообороте сбросится в статус «Черновик».
      </div>

      <div v-if="!canEdit" class="notice notice-info">
        Режим просмотра (только для чтения). Редактирование и формирование КМ ограничено вашей ролью.
      </div>

      <div v-if="canEdit && exists && !canDelete && deleteDisabledReason" class="notice notice-muted">
        Удаление КМ целиком сейчас недоступно: {{ deleteDisabledReason }}
      </div>

      <section class="card table-card">
        <div class="table-toolbar">
          <h2>Спецификация КМ</h2>

          <div v-if="canEdit || exists" class="km-title-field">
            <label v-if="canEdit" class="title-label">
              <span>Название КМ</span>
              <input
                v-model="kmTitle"
                type="text"
                class="title-input"
                :class="{ invalid: validationAttempted && !normalizedTitle }"
                placeholder="Введите название КМ"
                maxlength="200"
              />
            </label>
            <div v-else class="title-readonly">
              <span class="title-caption">Название КМ:</span>
              <strong>{{ kmTitle || '—' }}</strong>
            </div>
            <small class="pdf-name-hint">Файл PDF: {{ previewFileName }}</small>
          </div>
        </div>

        <div v-if="!rows.length" class="empty-state">
          <p class="muted">Строк КМ пока нет.</p>
          <button v-if="canEdit" type="button" class="primary" @click="addRow">
            Добавить первую строку
          </button>
        </div>

        <div v-else class="table-scroll">
          <table class="km-table">
            <thead>
              <tr>
                <th class="col-index">№</th>
                <th class="col-sticky">Тип профиля</th>
                <th v-for="col in manualColumns" :key="col.key">
                  {{ col.label }}
                </th>
                <th v-if="canEdit" class="col-actions"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, index) in rows" :key="row._key">
                <td class="col-index">{{ index + 1 }}</td>
                <td class="col-sticky">
                  <PartSearchSelect
                    v-model="row.partId"
                    :parts="parts"
                    :disabled="!canEdit"
                    :invalid="validationAttempted && !row.partId"
                  />
                </td>
                <td v-for="col in manualColumns" :key="col.key">
                  <input
                    v-if="canEdit"
                    v-model="row[col.key]"
                    type="text"
                    class="cell-input"
                    placeholder="Не указано"
                    maxlength="120"
                  />
                  <span v-else class="cell-readonly">
                    {{ displayValue(row[col.key]) }}
                  </span>
                </td>
                <td v-if="canEdit" class="col-actions">
                  <button
                    type="button"
                    class="remove-row-btn"
                    title="Удалить строку"
                    @click="removeRow(index)"
                  >
                    ×
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="canEdit && rows.length" class="table-footer">
          <button type="button" class="secondary" :disabled="saving || deleting" @click="addRow">
            + Добавить строку
          </button>
          <button type="button" class="primary save-btn" :disabled="saving || deleting" @click="handleSave">
            {{ saving ? 'Сохранение...' : 'Сохранить КМ' }}
          </button>
        </div>
      </section>
    </template>

    <OrderKmDiffModal
      :open="historyModalOpen"
      :order-id="orderId"
      :km-id="currentKmId"
      @close="historyModalOpen = false"
    />
  </main>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import BaseAlert from '../ShiftTasks/BaseAlert.vue'
import PartSearchSelect from './PartSearchSelect.vue'
import OrderKmDiffModal from './OrderKmDiffModal.vue'
import { downloadOrderFile } from '../../services/Orders/orders.service.js'
import {
  createOrderKm,
  deleteOrderKm,
  getOrderKm,
  getParts,
  listOrderKms,
  saveOrderKm
} from '../../services/Orders/order-km.service.js'

const manualColumns = [
  { key: 'profileGost', label: 'Гост профиля' },
  { key: 'steelGrade', label: 'Марка стали' },
  { key: 'steelGost', label: 'Гост стали' },
  { key: 'metal', label: 'Металл' },
  { key: 'totalWeight', label: 'Общая масса (т)' },
  { key: 'totalWeightPlus10', label: 'Общая масса (т) 10%' },
  { key: 'pricePerTon', label: 'Цена т' },
  { key: 'totalMetalPrice', label: 'Общая цена металла' },
  { key: 'sheetWeight', label: 'Вес листа' },
  { key: 'sheetCount', label: 'Кол-во листов' },
  { key: 'unfoldedLength', label: 'Длина развертки м' },
  { key: 'weightPerMeter', label: 'Вес 1 п.м' },
  { key: 'meterCount', label: 'Кол-во п/м' },
  { key: 'area', label: 'Площадь м²' }
]

const route = useRoute()
const router = useRouter()

const orderId = computed(() => Number(route.params.id))
const routeKmId = computed(() => (route.params.kmId ? Number(route.params.kmId) : null))
const isNewMode = computed(() => route.name === 'order-km-new')

const loading = ref(true)
const pendingTab = ref(null)
const saving = ref(false)
const deleting = ref(false)
const error = ref('')
const success = ref('')
const validationAttempted = ref(false)
const historyModalOpen = ref(false)

const exists = ref(false)
const currentKmId = ref(null)
const kmTitle = ref('')
const defaultTitle = ref('')
const kmTabs = ref([])
const order = ref(null)
const kmFile = ref(null)
const workflow = ref(null)
const canEdit = ref(false)
const canDelete = ref(false)
const deleteDisabledReason = ref(null)
const parts = ref([])
const rows = ref([])

let rowKeySeq = 1
let skipNextRouteLoad = false
let loadRequestSeq = 0

const willResetApproval = computed(() => Boolean(workflow.value && workflow.value.status !== 'draft'))
const normalizedTitle = computed(() => kmTitle.value.trim().replace(/\.pdf$/i, '').trim())
const previewFileName = computed(() => {
  const safe = (normalizedTitle.value || defaultTitle.value || `KM_order_${orderId.value}`)
    .replace(/[\\/:*?"<>|]+/g, '_')
    .trim()
  return `${safe || `KM_order_${orderId.value}`}.pdf`
})

function makeEmptyRow(item = {}) {
  const row = {
    _key: rowKeySeq++,
    id: item.id ?? null,
    partId: item.partId ?? null
  }
  for (const col of manualColumns) {
    row[col.key] = item[col.key] ?? ''
  }
  return row
}

function applyKmResponse(data) {
  exists.value = Boolean(data?.exists)
  currentKmId.value = data?.id ?? null
  kmTitle.value = data?.title ?? data?.defaultTitle ?? ''
  defaultTitle.value = data?.defaultTitle ?? ''
  kmTabs.value = Array.isArray(data?.kms) ? data.kms : []
  order.value = data?.order ?? null
  kmFile.value = data?.file ?? null
  workflow.value = data?.workflow ?? null
  canEdit.value = Boolean(data?.permissions?.canEdit)
  canDelete.value = Boolean(data?.permissions?.canDelete)
  deleteDisabledReason.value = data?.permissions?.deleteDisabledReason ?? null

  const items = Array.isArray(data?.items) ? data.items : []
  rows.value = items.map(makeEmptyRow)
}

function applyNewMode(listData) {
  exists.value = false
  currentKmId.value = null
  defaultTitle.value = listData?.defaultTitle ?? ''
  kmTitle.value = defaultTitle.value
  kmTabs.value = Array.isArray(listData?.kms) ? listData.kms : []
  order.value = listData?.order ?? null
  kmFile.value = null
  workflow.value = null
  canEdit.value = Boolean(listData?.permissions?.canEdit)
  canDelete.value = false
  deleteDisabledReason.value = null
  rows.value = canEdit.value ? [makeEmptyRow()] : []
}

function setMessage(type, message) {
  error.value = type === 'error' ? message : ''
  success.value = type === 'success' ? message : ''
}

function addRow() {
  rows.value.push(makeEmptyRow())
}

function removeRow(index) {
  rows.value.splice(index, 1)
}

function displayValue(value) {
  return value !== null && value !== undefined && String(value).trim() !== ''
    ? String(value)
    : 'Не указано'
}

function approvalStatusLabel(status) {
  return {
    draft: 'Черновик',
    in_approval: 'На согласовании',
    approved: 'Согласован',
    remarks: 'Есть замечания',
    rejected: 'Отклонён',
    revoked: 'Отозван'
  }[status] ?? status
}

async function ensurePartsLoaded() {
  if (parts.value.length) return
  const partsData = await getParts()
  parts.value = Array.isArray(partsData?.parts) ? partsData.parts : []
}

function beginTabSwitch(target, event) {
  if (event && (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0)) {
    return
  }

  const alreadyActive = target === 'new'
    ? isNewMode.value
    : (!isNewMode.value && routeKmId.value === target)

  if (alreadyActive) {
    if (pendingTab.value !== null) {
      pendingTab.value = null
      loading.value = false
    }
    return
  }

  pendingTab.value = target
  loading.value = true
  historyModalOpen.value = false
  setMessage('', '')
}

async function loadAll() {
  if (skipNextRouteLoad) {
    skipNextRouteLoad = false
    pendingTab.value = null
    return
  }

  const requestSeq = ++loadRequestSeq
  loading.value = true
  validationAttempted.value = false
  historyModalOpen.value = false
  setMessage('', '')

  try {
    await ensurePartsLoaded()

    if (route.name === 'order-km-index') {
      const listData = await listOrderKms(orderId.value)
      const list = Array.isArray(listData?.kms) ? listData.kms : []
      if (list.length) {
        await router.replace({ name: 'order-km', params: { id: orderId.value, kmId: list[0].id } })
        return
      }
      if (listData?.permissions?.canEdit) {
        await router.replace({ name: 'order-km-new', params: { id: orderId.value } })
        return
      }
      applyNewMode(listData)
      return
    }

    if (isNewMode.value) {
      const listData = await listOrderKms(orderId.value)
      if (!listData?.permissions?.canEdit && listData?.kms?.length) {
        await router.replace({ name: 'order-km', params: { id: orderId.value, kmId: listData.kms[0].id } })
        return
      }
      applyNewMode(listData)
      return
    }

    if (routeKmId.value) {
      const kmData = await getOrderKm(orderId.value, routeKmId.value)
      applyKmResponse(kmData)
    }
  } catch (exception) {
    setMessage('error', exception?.response?.data?.message || 'Не удалось загрузить конструктор КМ.')
  } finally {
    if (requestSeq === loadRequestSeq) {
      loading.value = false
      pendingTab.value = null
    }
  }
}

async function handleSave() {
  validationAttempted.value = true
  setMessage('', '')

  const title = normalizedTitle.value
  if (!title) {
    setMessage('error', 'Укажите название КМ.')
    return
  }

  const duplicateTab = kmTabs.value.find(
    tab => tab.id !== currentKmId.value && tab.title.trim().toLowerCase() === title.toLowerCase()
  )
  if (duplicateTab) {
    setMessage('error', 'КМ с таким названием уже существует в этом заказе.')
    return
  }

  if (!rows.value.length) {
    setMessage('error', 'Добавьте хотя бы одну строку КМ (для удаления КМ целиком используйте кнопку «Удалить КМ»).')
    return
  }

  const invalidIndex = rows.value.findIndex(row => !row.partId)
  if (invalidIndex !== -1) {
    setMessage('error', `В строке №${invalidIndex + 1} необходимо выбрать деталь (Тип профиля) из справочника.`)
    return
  }

  if (willResetApproval.value) {
    const confirmed = window.confirm(
      `Документ КМ сейчас находится в статусе «${approvalStatusLabel(workflow.value.status)}».\n\n` +
      'При сохранении PDF-файл будет заменён на новый, а согласование сброшено в статус «Черновик» (потребуется запустить согласование заново).\n\n' +
      'Продолжить сохранение?'
    )
    if (!confirmed) return
  }

  saving.value = true
  try {
    const payloadItems = rows.value.map(row => {
      const item = { id: row.id, partId: row.partId }
      for (const col of manualColumns) {
        const val = typeof row[col.key] === 'string' ? row[col.key].trim() : row[col.key]
        item[col.key] = val === '' ? null : val
      }
      return item
    })

    const saved = exists.value && currentKmId.value
      ? await saveOrderKm(orderId.value, currentKmId.value, title, payloadItems)
      : await createOrderKm(orderId.value, title, payloadItems)

    validationAttempted.value = false
    const wasNew = !exists.value
    applyKmResponse(saved)
    window.dispatchEvent(new CustomEvent('app:notifications-refresh'))

    if (wasNew && saved?.id) {
      skipNextRouteLoad = true
      await router.replace({ name: 'order-km', params: { id: orderId.value, kmId: saved.id } })
    }

    if (saved.unchanged) {
      setMessage('success', 'Изменений в КМ не обнаружено.')
    } else if (saved.approvalReset) {
      setMessage('success', 'КМ сохранён, PDF-файл обновлён. Согласование документа сброшено в статус «Черновик» — запустите его повторно в документообороте.')
    } else {
      setMessage('success', 'КМ сохранён, PDF-файл сформирован и прикреплён к заказу и документообороту.')
    }
  } catch (exception) {
    setMessage('error', exception?.response?.data?.message || 'Не удалось сохранить КМ.')
  } finally {
    saving.value = false
  }
}

async function handleDelete() {
  if (!currentKmId.value) return

  const confirmed = window.confirm(
    `Удалить КМ «${kmTitle.value}» целиком?\n\n` +
    'Таблица КМ, сформированный PDF-файл и черновик в документообороте будут удалены. Запись об удалении сохранится в истории изменений заказа.'
  )
  if (!confirmed) return

  deleting.value = true
  setMessage('', '')

  try {
    const result = await deleteOrderKm(orderId.value, currentKmId.value)
    window.dispatchEvent(new CustomEvent('app:notifications-refresh'))
    const remaining = Array.isArray(result?.remainingKms) ? result.remainingKms : []

    if (remaining.length) {
      await router.replace({ name: 'order-km', params: { id: orderId.value, kmId: remaining[0].id } })
    } else {
      await router.push({ name: 'orders', query: { id: orderId.value } })
    }
  } catch (exception) {
    setMessage('error', exception?.response?.data?.message || 'Не удалось удалить КМ.')
  } finally {
    deleting.value = false
  }
}

async function downloadPdf() {
  if (!kmFile.value) return
  try {
    await downloadOrderFile(kmFile.value)
  } catch (exception) {
    setMessage('error', exception?.response?.data?.message || 'Не удалось скачать PDF.')
  }
}

const stopAfterEach = router.afterEach((to, _from, failure) => {
  if (!failure || pendingTab.value === null) return

  const matchesPending = pendingTab.value === 'new'
    ? to.name === 'order-km-new'
    : (to.name === 'order-km' && Number(to.params.kmId) === pendingTab.value)

  if (matchesPending) {
    pendingTab.value = null
    loading.value = false
  }
})

onMounted(loadAll)
onBeforeUnmount(stopAfterEach)
watch([orderId, routeKmId, isNewMode, () => route.name], loadAll)
</script>

<style scoped>
.km-page {
  width: 100%;
  min-width: 0;
  min-height: 100vh;
  padding: 28px 32px;
  background: #f4f6f8;
  color: #17202a;
  text-align: left;
}

.km-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 14px;
}

.km-header > div:first-child {
  min-width: 0;
  flex: 1 1 auto;
}

.km-tabs {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-bottom: 12px;
}

.km-tab {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  max-width: 280px;
  padding: 8px 14px;
  border: 1px solid #dbe3ee;
  border-radius: 10px;
  background: #ffffff;
  color: #526170;
  font-size: 13px;
  font-weight: 700;
  text-decoration: none;
}

.km-tab:hover {
  background: #eef4ff;
  color: #1f63b6;
}

.km-tab.active {
  border-color: #1f63b6;
  background: #1f63b6;
  color: #ffffff;
}

.km-tab-new {
  border-style: dashed;
  color: #1f63b6;
}

.km-tab-new.active {
  border-style: solid;
}

.tab-title {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.tab-dot {
  flex: 0 0 auto;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #94a3b8;
}

.dot-approved { background: #16a34a; }
.dot-in_approval { background: #3b82f6; }
.dot-remarks { background: #f59e0b; }
.dot-rejected { background: #dc2626; }

.km-tab.active .tab-dot {
  box-shadow: 0 0 0 2px rgba(255, 255, 255, 0.75);
}

.alert-slot {
  min-height: 48px;
  margin-bottom: 14px;
  display: flex;
  align-items: center;
}

.alert-slot :deep(.alert) {
  width: 100%;
  margin-bottom: 0;
}

.alert-saving {
  width: 100%;
  padding: 12px 14px;
  border-radius: 12px;
  background: #eef4ff;
  color: #1f63b6;
  font-weight: 700;
  font-size: 14px;
}

h1 {
  margin: 0 0 6px;
  font-size: 32px;
}

h2 {
  margin: 0;
  font-size: 20px;
}

.subtitle,
.muted {
  margin: 0;
  color: #607080;
  font-size: 14px;
}

.header-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  flex-shrink: 0;
  gap: 10px;
}

.card {
  border: 1px solid #e1e7ef;
  border-radius: 18px;
  background: #ffffff;
  box-shadow: 0 12px 30px rgba(18, 38, 63, 0.05);
}

.loading-box {
  padding: 28px;
  color: #607080;
}

.notice {
  margin-bottom: 16px;
  padding: 12px 16px;
  border-radius: 12px;
  font-size: 14px;
}

.notice-warning {
  border: 1px solid #f59e0b;
  background: #fffbeb;
  color: #92400e;
}

.notice-info {
  border: 1px solid #93c5fd;
  background: #eff6ff;
  color: #1e40af;
}

.notice-muted {
  border: 1px solid #e1e7ef;
  background: #f8fafc;
  color: #526170;
}

.table-card {
  padding: 20px;
}

.table-toolbar {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 16px;
  margin-bottom: 16px;
}

.km-title-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: min(380px, 100%);
  flex: 1 1 320px;
  max-width: 520px;
}

.title-label {
  display: grid;
  gap: 5px;
  font-size: 13px;
  font-weight: 700;
  color: #526170;
}

.title-input {
  width: 100%;
  padding: 8px 11px;
  border: 1px solid #cbd5e1;
  border-radius: 9px;
  background: #ffffff;
  color: #17202a;
  font-size: 14px;
  font-weight: 600;
  box-sizing: border-box;
}

.title-input:focus {
  outline: none;
  border-color: #2f80ed;
  box-shadow: 0 0 0 2px rgba(47, 128, 237, 0.15);
}

.title-input.invalid {
  border-color: #d92d20;
  background: #fff5f5;
}

.title-readonly {
  display: flex;
  align-items: baseline;
  gap: 8px;
  font-size: 14px;
}

.title-caption {
  color: #607080;
}

.pdf-name-hint {
  color: #607080;
  font-size: 12px;
}

.empty-state {
  padding: 32px;
  text-align: center;
  display: grid;
  justify-items: center;
  gap: 12px;
}

.table-scroll {
  overflow-x: auto;
  padding-bottom: 12px;
  border: 1px solid #e1e7ef;
  border-radius: 12px;
  background: #ffffff;
  scrollbar-width: thin;
}

.km-table {
  width: max-content;
  min-width: 100%;
  border-collapse: separate;
  border-spacing: 0;
  font-size: 13px;
}

.km-table th,
.km-table td {
  padding: 8px 8px;
  border-right: 1px solid #e5eaf1;
  border-bottom: 1px solid #e5eaf1;
  background: #ffffff;
  vertical-align: middle;
}

.km-table thead th {
  position: sticky;
  top: 0;
  z-index: 2;
  background: #f1f5f9;
  color: #17202a;
  font-weight: 700;
  text-align: center;
  white-space: nowrap;
  padding: 10px 10px;
}

.km-table .col-index {
  width: 40px;
  text-align: center;
  color: #607080;
  font-weight: 700;
}

.km-table .col-sticky {
  position: sticky;
  left: 0;
  z-index: 3;
  min-width: 240px;
  box-shadow: 2px 0 6px rgba(15, 23, 42, 0.05);
}

.km-table thead .col-sticky {
  z-index: 4;
  background: #e8effa;
}

.km-table .col-actions {
  width: 44px;
  text-align: center;
}

.cell-input {
  width: 130px;
  padding: 7px 8px;
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  background: #ffffff;
  color: #17202a;
  font-size: 13px;
}

.cell-input:focus {
  outline: none;
  border-color: #2f80ed;
  box-shadow: 0 0 0 2px rgba(47, 128, 237, 0.15);
}

.cell-readonly {
  display: inline-block;
  min-width: 110px;
  padding: 4px 2px;
  color: #17202a;
}

.remove-row-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
  padding: 0;
  border: none;
  border-radius: 8px;
  background: #fff0f0;
  color: #b42318;
  font-size: 17px;
  line-height: 1;
  font-weight: 700;
  cursor: pointer;
}

.remove-row-btn:hover {
  background: #ffe0e0;
}

.table-footer {
  margin-top: 16px;
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
}

.save-btn {
  min-width: 156px;
}

button.primary,
button.secondary,
button.danger,
.workflow-pill {
  padding: 10px 16px;
  border-radius: 10px;
  font-size: 14px;
  line-height: 1.25;
  font-weight: 700;
  cursor: pointer;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border: 1px solid transparent;
  box-sizing: border-box;
}

button.primary {
  background: #1f63b6;
  color: #ffffff;
}

button.primary:hover:not(:disabled) {
  background: #185199;
}

button.secondary {
  background: #eef4ff;
  color: #1f63b6;
  border-color: #d6e4ff;
}

button.secondary:hover:not(:disabled) {
  background: #dce9ff;
}

button.danger {
  background: #fff5f5;
  color: #b42318;
  border-color: #f0caca;
}

button.danger:hover:not(:disabled) {
  background: #ffe5e5;
}

button:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.workflow-pill {
  background: #f1f5f9;
  color: #1f63b6;
  border-color: #dbe3ee;
}

.workflow-pill:hover {
  background: #eef4ff;
}

@media (max-width: 1024px) {
  .km-header {
    flex-direction: column;
  }

  .header-actions {
    justify-content: flex-start;
  }
}
</style>
