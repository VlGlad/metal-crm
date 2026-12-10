<template>
  <main class="orders-page">
    <header class="orders-header">
      <div>
        <h1>Заказы</h1>
        <p class="subtitle">Документы для анализа и запуска заказа в производство.</p>
      </div>

      <div class="header-actions">
        <button class="secondary" :disabled="loading" @click="loadOrders(form.id)">
          Обновить
        </button>
        <button v-if="canCreate" class="primary" @click="startCreating">
          Новый заказ
        </button>
      </div>
    </header>

    <BaseAlert v-if="error" type="error" :message="error" />
    <BaseAlert v-if="success" type="success" :message="success" />

    <section class="orders-layout">
      <aside class="orders-list card">
        <div class="list-header">
          <h2>Список заказов</h2>
          <span class="counter">{{ orders.length }}</span>
        </div>

        <p v-if="loading" class="muted">Загрузка...</p>
        <p v-else-if="!orders.length" class="muted">Заказов пока нет.</p>

        <button
          v-for="order in orders"
          :key="order.id"
          class="order-item"
          :class="{ active: order.id === form.id }"
          @click="selectOrder(order)"
        >
          <span class="order-title">
            <strong>{{ order.number || 'Без номера' }}</strong>
            <i :class="statusClass(order.status)">
              {{ statusLabel(order.status) }}
            </i>
          </span>
          <span>{{ order.name }}</span>
          <small>Обновлён {{ formatDateTime(order.updatedAt) }}</small>
        </button>
      </aside>

      <section class="order-editor card">
        <div class="editor-heading">
          <div>
            <h2>{{ form.id ? 'Карточка заказа' : 'Новый заказ' }}</h2>
            <p class="muted">
              Сначала сохраните карточку, затем загрузите документы.
            </p>
          </div>

          <button
            v-if="form.id && form.permissions.canIssue && form.status !== 'in_work'"
            class="issue-button"
            :disabled="saving || uploading"
            @click="issue"
          >
            Отдать в работу
          </button>
        </div>

        <form class="order-form" @submit.prevent="saveOrder">
          <div class="form-grid">
            <label>
              Номер заказа
              <input
                v-model="form.number"
                type="text"
                placeholder="ЗК-00124"
                :disabled="!canEditForm"
              />
            </label>

            <label>
              Наименование заказа
              <input
                v-model="form.name"
                type="text"
                placeholder="Металлоконструкции секции А"
                :disabled="!canEditForm"
              />
            </label>

            <label class="responsible-field">
              Ответственный
              <select v-model.number="form.responsibleId" :disabled="!canEditForm">
                <option :value="null">Не назначен</option>
                <option v-for="user in responsibleOptions" :key="user.id" :value="user.id">
                  {{ user.name }}
                </option>
              </select>
            </label>
          </div>

          <div v-if="canEditForm" class="save-row">
            <button class="primary" type="submit" :disabled="saving">
              {{ saving ? 'Сохранение...' : 'Сохранить заказ' }}
            </button>
          </div>
        </form>

        <section class="documents">
          <article
            v-for="documentType in documentTypes"
            :key="documentType.value"
            class="document-card"
          >
            <div class="document-header">
              <div>
                <h3>{{ documentType.label }}</h3>
                <p>{{ documentType.description }}</p>
              </div>

              <span class="file-count">
                {{ fileCount(documentType.value) }}
              </span>
            </div>

            <div v-if="!documentPermission(documentType.value).canView" class="restricted">
              Доступ к документам ограничен вашей ролью.
            </div>

            <template v-else>
              <div v-if="documents(documentType.value).length" class="file-list">
                <div
                  v-for="file in documents(documentType.value)"
                  :key="file.id"
                  class="file-row"
                >
                  <button class="file-name" type="button" @click="download(file)">
                    {{ file.name }}
                  </button>

                  <span>{{ formatFileSize(file.size) }}</span>
                  <span>{{ formatDateTime(file.uploadedAt) }}</span>

                  <div class="file-links">
                    <RouterLink
                      v-if="file.workflowId"
                      class="workflow-link"
                      :to="{ name: 'document-workflows', query: { id: file.workflowId } }"
                    >
                      Согласование: {{ approvalStatusLabel(file.approvalStatus) }}
                    </RouterLink>

                    <RouterLink
                      v-if="file.isKmConstructor && file.kmId && form.permissions.canViewKm && form.id"
                      class="km-constructor-link"
                      :to="{ name: 'order-km', params: { id: form.id, kmId: file.kmId } }"
                    >
                      Открыть в конструкторе
                    </RouterLink>
                  </div>

                  <button
                    v-if="documentPermission(documentType.value).canUpload && !file.isKmConstructor && (!file.workflowId || file.approvalStatus === 'draft')"
                    class="remove-file"
                    type="button"
                    title="Удалить файл"
                    @click="removeFile(file)"
                  >
                    ×
                  </button>
                </div>
              </div>

              <p v-else class="muted">Файлы ещё не загружены.</p>

              <div class="document-actions">
                <template v-if="documentType.value === 'km_project'">
                  <RouterLink
                    v-if="form.permissions.canManageKm && form.id"
                    class="km-action-btn"
                    :to="{ name: 'order-km-new', params: { id: form.id } }"
                  >
                    Формирование КМ
                  </RouterLink>
                  <span
                    v-else-if="form.permissions.canManageKm && !form.id"
                    class="km-action-btn disabled"
                  >
                    Формирование КМ
                  </span>
                  <RouterLink
                    v-else-if="form.permissions.canViewKm && form.firstKmId && form.id"
                    class="km-action-btn"
                    :to="{ name: 'order-km', params: { id: form.id, kmId: form.firstKmId } }"
                  >
                    Открыть в конструкторе
                  </RouterLink>
                </template>

                <label
                  v-if="documentPermission(documentType.value).canUpload"
                  class="upload-control"
                  :class="{ disabled: !form.id || uploading }"
                >
                  <span>{{ form.id ? 'Добавить файлы' : 'Сначала сохраните заказ' }}</span>
                  <input
                    type="file"
                    multiple
                    :disabled="!form.id || uploading"
                    @change="upload(documentType.value, $event)"
                  />
                </label>
              </div>
            </template>
          </article>
        </section>

        <footer v-if="form.status === 'in_work'" class="issued-info">
          Заказ отдан в работу
          <strong>{{ formatDateTime(form.issuedAt) }}</strong>
          Ответственный: 
          <strong><span v-if="form.responsible">— {{ form.responsible }}</span></strong>
        </footer>

        <section v-if="form.id" class="order-history">
          <button
            class="secondary"
            type="button"
            :aria-expanded="historyOpen"
            aria-controls="order-history-table"
            @click="toggleHistory"
          >
            {{ historyOpen ? 'Скрыть историю изменений' : 'Показать историю изменений' }}
          </button>

          <div v-if="historyOpen" id="order-history-table" class="history-content">
            <p v-if="historyLoading && !historyRows.length" class="muted">Загрузка истории...</p>
            <p v-if="historyError" class="history-error" role="alert">{{ historyError }}</p>
            <p v-if="!historyLoading && !historyError && !historyRows.length" class="muted">
              {{ historyCursor === null ? 'Изменений пока нет.' : 'Доступные изменения не найдены. Можно загрузить более ранние записи.' }}
            </p>

            <div v-if="historyRows.length" class="history-table-wrap">
              <table class="history-table">
                <thead>
                  <tr>
                    <th>Дата и время</th>
                    <th>Автор</th>
                    <th>Действие</th>
                    <th>Поле</th>
                    <th>Было</th>
                    <th>Стало</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="row in historyRows" :key="row.key">
                    <td>{{ formatDateTime(row.createdAt) }}</td>
                    <td>{{ row.actor || 'Не указан' }}</td>
                    <td>{{ auditActionLabel(row.action) }}</td>
                    <td>{{ auditFieldLabel(row.field, row.documentType, row.kmTitle) }}</td>
                    <td>{{ formatAuditValue(row.field, row.oldValue) }}</td>
                    <td>
                      <span>{{ formatAuditValue(row.field, row.newValue) }}</span>
                      <button
                        v-if="row.kmAuditLogId"
                        type="button"
                        class="km-diff-btn"
                        @click="openKmDiff(row.kmAuditLogId)"
                      >
                        Было / Стало
                      </button>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <button
              v-if="historyCursor !== null"
              class="secondary history-more"
              type="button"
              :disabled="historyLoading"
              @click="loadHistory"
            >
              {{ historyLoading ? 'Загрузка...' : 'Показать ещё' }}
            </button>
          </div>
        </section>
      </section>
    </section>

    <OrderKmDiffModal
      :open="kmDiffModal.open"
      :order-id="form.id"
      :log-id="kmDiffModal.logId"
      @close="kmDiffModal.open = false"
    />
  </main>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import BaseAlert from '../ShiftTasks/BaseAlert.vue'
import OrderKmDiffModal from './OrderKmDiffModal.vue'
import {
  createOrder,
  deleteOrderFile,
  downloadOrderFile,
  getOrderChanges,
  getOrderResponsibleCandidates,
  getOrders,
  issueOrder,
  updateOrder,
  uploadOrderFiles
} from '../../services/Orders/orders.service.js'

const documentTypes = [
  {
    value: 'km_project',
    label: 'КМ',
    description: 'Проект на изготовление конструкций.'
  },
  {
    value: 'order_calculation',
    label: 'Калькуляция заказа',
    description: 'Расчёт стоимости и экономические материалы.'
  },
  {
    value: 'specification_and_contracts',
    label: 'Заключение спецификации и договоры',
    description: 'Спецификации, договоры и документы отдела продаж.'
  },
  {
    value: 'order_supporting_documents',
    label: 'Письма согласования и технические требования',
    description: 'Дополнительные материалы по заказу: письма, техтребования и прочие файлы.'
  }
]

const orders = ref([])
const responsibleCandidates = ref([])
const canCreate = ref(false)
const loading = ref(false)
const saving = ref(false)
const uploading = ref(false)
const error = ref('')
const success = ref('')
const historyOpen = ref(false)
const historyLoading = ref(false)
const historyError = ref('')
const historyRows = ref([])
const historyCursor = ref(null)
const kmDiffModal = reactive({ open: false, logId: null })
let historyRequestVersion = 0
const form = reactive(emptyOrder())
const route = useRoute()

const canEditForm = computed(() => {
  return !form.id ? canCreate.value : Boolean(form.permissions.canEdit)
})

const responsibleOptions = computed(() => {
  const options = [...responsibleCandidates.value]

  if (form.responsibleId && !options.some(user => user.id === form.responsibleId)) {
    options.push({ id: form.responsibleId, name: form.responsible || `Сотрудник #${form.responsibleId}` })
  }

  return options
})

function emptyOrder() {
  return {
    id: null,
    number: '',
    name: '',
    status: 'draft',
    hasKm: false,
    firstKmId: null,
    documents: emptyDocuments(),
    permissions: {
      canEdit: false,
      canIssue: false,
      canManageKm: false,
      canViewKm: false,
      documents: emptyDocumentPermissions()
    },
    responsibleId: null,
    responsible: null,
    issuedBy: null,
    issuedAt: null,
    updatedAt: null
  }
}

function emptyDocuments() {
  return Object.fromEntries(documentTypes.map(type => [type.value, []]))
}

function emptyDocumentPermissions() {
  return Object.fromEntries(documentTypes.map(type => [
    type.value,
    { canView: false, canUpload: false }
  ]))
}

function normalizeOrder(order = {}) {
  return {
    ...emptyOrder(),
    ...order,
    number: order.number ?? '',
    name: order.name ?? '',
    documents: {
      ...emptyDocuments(),
      ...(order.documents ?? {})
    },
    permissions: {
      ...emptyOrder().permissions,
      ...(order.permissions ?? {}),
      documents: {
        ...emptyDocumentPermissions(),
        ...(order.permissions?.documents ?? {})
      }
    }
  }
}

function setMessage(type, message) {
  error.value = type === 'error' ? message : ''
  success.value = type === 'success' ? message : ''
}

function startCreating() {
  resetHistory()
  Object.assign(form, emptyOrder())
  form.permissions.canEdit = canCreate.value
  setMessage('', '')
}

function selectOrder(order) {
  resetHistory()
  Object.assign(form, normalizeOrder(order))
  setMessage('', '')
}

function resetHistory() {
  historyRequestVersion += 1
  historyOpen.value = false
  historyLoading.value = false
  historyError.value = ''
  historyRows.value = []
  historyCursor.value = null
  kmDiffModal.open = false
  kmDiffModal.logId = null
}

function openKmDiff(logId) {
  kmDiffModal.logId = logId
  kmDiffModal.open = true
}

function toggleHistory() {
  if (historyOpen.value) {
    resetHistory()
    return
  }

  resetHistory()
  historyOpen.value = true
  loadHistory()
}

async function loadHistory() {
  if (!historyOpen.value || !form.id || historyLoading.value) return

  const requestVersion = historyRequestVersion
  const orderId = form.id
  historyLoading.value = true
  historyError.value = ''

  try {
    const data = await getOrderChanges(orderId, historyCursor.value)
    if (requestVersion !== historyRequestVersion || form.id !== orderId) return

    const changes = Array.isArray(data?.changes) ? data.changes : []
    const rows = changes.flatMap(change => {
      const fields = change.fields?.length ? change.fields : [{ field: null }]
      return fields.map((field, index) => ({
        key: `${change.id}-${index}`,
        createdAt: change.createdAt,
        actor: change.actor,
        action: change.action,
        field: field.field,
        documentType: field.documentType,
        kmTitle: field.kmTitle ?? null,
        oldValue: field.oldValue,
        newValue: field.newValue,
        kmAuditLogId: field.kmAuditLogId ?? null
      }))
    })

    historyRows.value.push(...rows)
    historyCursor.value = data?.nextCursor ?? null
  } catch (exception) {
    if (requestVersion === historyRequestVersion) {
      historyError.value = errorMessage(exception, 'Не удалось загрузить историю изменений.')
    }
  } finally {
    if (requestVersion === historyRequestVersion) historyLoading.value = false
  }
}

async function loadOrders(selectedId = null) {
  loading.value = true

  try {
    const data = await getOrders()
    orders.value = Array.isArray(data?.orders) ? data.orders.map(normalizeOrder) : []
    canCreate.value = Boolean(data?.canCreate)

    if (selectedId) {
      const selected = orders.value.find(order => order.id === selectedId)

      if (selected) {
        selectOrder(selected)
      }
    } else if (!form.id && orders.value.length && !canCreate.value) {
      selectOrder(orders.value[0])
    }
  } catch (exception) {
    setMessage('error', errorMessage(exception, 'Не удалось загрузить заказы.'))
  } finally {
    loading.value = false
  }
}

async function saveOrder() {
  if (!form.name.trim()) {
    setMessage('error', 'Укажите наименование заказа.')
    return
  }

  saving.value = true
  setMessage('', '')

  const payload = {
    number: form.number.trim(),
    name: form.name.trim(),
    responsibleId: form.responsibleId
  }

  try {
    const saved = form.id
      ? await updateOrder(form.id, payload)
      : await createOrder(payload)

    Object.assign(form, normalizeOrder(saved))
    await loadOrders(saved.id)
    setMessage('success', 'Заказ сохранён.')
  } catch (exception) {
    setMessage('error', errorMessage(exception, 'Не удалось сохранить заказ.'))
  } finally {
    saving.value = false
  }
}

async function upload(type, event) {
  const files = Array.from(event.target.files ?? [])
  event.target.value = ''

  if (!form.id || !files.length) {
    return
  }

  uploading.value = true
  setMessage('', '')

  try {
    const updated = await uploadOrderFiles(form.id, type, files)
    Object.assign(form, normalizeOrder(updated))
    await loadOrders(updated.id)
    setMessage('success', 'Файлы загружены.')
  } catch (exception) {
    setMessage('error', errorMessage(exception, 'Не удалось загрузить файлы.'))
  } finally {
    uploading.value = false
  }
}

async function removeFile(file) {
  if (!window.confirm(`Удалить файл «${file.name}»?`)) {
    return
  }

  uploading.value = true
  setMessage('', '')

  try {
    const updated = await deleteOrderFile(form.id, file.id)
    Object.assign(form, normalizeOrder(updated))
    await loadOrders(updated.id)
    setMessage('success', 'Файл удалён.')
  } catch (exception) {
    setMessage('error', errorMessage(exception, 'Не удалось удалить файл.'))
  } finally {
    uploading.value = false
  }
}

async function download(file) {
  try {
    await downloadOrderFile(file)
  } catch (exception) {
    setMessage('error', errorMessage(exception, 'Не удалось скачать файл.'))
  }
}

async function issue() {
  if (!window.confirm('Отдать заказ в работу? После этого действие нельзя будет отменить.')) {
    return
  }

  saving.value = true
  setMessage('', '')

  try {
    const updated = await issueOrder(form.id)
    Object.assign(form, normalizeOrder(updated))
    await loadOrders(updated.id)
    setMessage('success', 'Заказ отдан в работу.')
  } catch (exception) {
    setMessage('error', errorMessage(exception, 'Не удалось отдать заказ в работу.'))
  } finally {
    saving.value = false
  }
}

function documents(type) {
  return Array.isArray(form.documents[type]) ? form.documents[type] : []
}

function documentPermission(type) {
  return form.permissions.documents[type] ?? { canView: false, canUpload: false }
}

function fileCount(type) {
  if (!documentPermission(type).canView) {
    return '—'
  }

  return documents(type).length
}

function statusLabel(status) {
  return {
    draft: 'Черновик',
    potential: 'Потенциальный',
    in_work: 'В работе',
    completed: 'Выполненный'
  }[status] ?? status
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

function statusClass(status) {
  return {
    potential: 'status-potential',
    in_work: 'status-work',
    completed: 'status-completed'
  }[status] ?? 'status-draft'
}

function auditActionLabel(action) {
  return {
    create: 'Создание',
    update: 'Изменение',
    delete: 'Удаление',
    file_upload: 'Загрузка документа',
    file_delete: 'Удаление документа',
    file_update: 'Изменение документа',
    km_create: 'Создание КМ',
    km_update: 'Изменение КМ',
    km_delete: 'Удаление КМ'
  }[action] || action
}

function auditFieldLabel(field, documentType, kmTitle = null) {
  if (field === 'km_constructor') {
    return kmTitle ? `Конструктор КМ (${kmTitle})` : 'Конструктор КМ'
  }

  if (field === 'document') {
    const type = documentTypes.find(item => item.value === documentType)
    return type ? `Документ: ${type.label}` : 'Документ'
  }

  return {
    number: 'Номер заказа',
    name: 'Наименование заказа',
    status: 'Статус',
    issuedAt: 'Время выдачи в работу',
    responsible: 'Ответственный'
  }[field] || '—'
}

function formatAuditValue(field, value) {
  if (value === null || value === undefined || value === '') return '—'
  if (field === 'status') return statusLabel(value)
  if (field === 'issuedAt') return formatDateTime(value)
  return String(value)
}

function formatDateTime(value) {
  if (!value) return '—'
  return new Date(value).toLocaleString('ru-RU')
}

function formatFileSize(bytes) {
  if (bytes < 1024) return `${bytes} Б`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} КБ`
  return `${(bytes / 1024 / 1024).toFixed(1)} МБ`
}

function errorMessage(exception, fallback) {
  return exception?.response?.data?.message || exception?.message || fallback
}

async function loadResponsibleCandidates() {
  try {
    const data = await getOrderResponsibleCandidates()
    responsibleCandidates.value = Array.isArray(data?.users) ? data.users : []
  } catch (exception) {
    setMessage('error', errorMessage(exception, 'Не удалось загрузить список ответственных.'))
  }
}

onMounted(async () => {
  await loadOrders(Number(route.query.id) || null)

  if (canCreate.value) {
    await loadResponsibleCandidates()
  }
})
</script>

<style scoped>
.orders-page {
  width: 100%;
  min-width: 0;
  min-height: 100vh;
  padding: 32px;
  background: #f4f6f8;
  color: #17202a;
}

.orders-header,
.header-actions,
.list-header,
.order-title,
.editor-heading,
.save-row,
.document-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
}

.orders-header,
.editor-heading {
  align-items: flex-start;
}

.orders-header {
  margin-bottom: 24px;
}

h1,
h2,
h3,
p {
  margin-top: 0;
}

h1 {
  margin-bottom: 8px;
}

.subtitle,
.muted {
  color: #607080;
}

.orders-layout {
  display: grid;
  grid-template-columns: minmax(280px, 340px) minmax(0, 1fr);
  gap: 20px;
}

.card {
  min-width: 0;
  border: 1px solid #e1e7ef;
  border-radius: 18px;
  background: #ffffff;
  box-shadow: 0 12px 30px rgba(18, 38, 63, 0.05);
}

.orders-list,
.order-editor {
  padding: 20px;
}

.orders-list {
  align-self: start;
  display: grid;
  gap: 10px;
}

.counter,
.file-count {
  padding: 4px 8px;
  border-radius: 999px;
  background: #eef4ff;
  color: #1f63b6;
  font-size: 12px;
  font-weight: 800;
}

.order-item {
  display: grid;
  gap: 6px;
  width: 100%;
  padding: 13px;
  border: 1px solid #e1e7ef;
  border-radius: 12px;
  background: #fff;
  color: inherit;
  text-align: left;
}

.order-item.active {
  border-color: #2f80ed;
  background: #eef4ff;
}

.order-item span,
.order-item small {
  overflow-wrap: anywhere;
}

.order-item small {
  color: #607080;
}

.order-title i {
  padding: 4px 7px;
  border-radius: 999px;
  font-size: 10px;
  font-style: normal;
}

.status-draft {
  background: #f1f5f9;
  color: #526170;
}

.status-work {
  background: #eaf8ef;
  color: #16703b;
}

.status-potential {
  background: #fff4de;
  color: #895500;
}

.status-completed {
  background: #e7f0ff;
  color: #2458a6;
}

.workflow-link {
  color: #2458a6;
  font-size: 12px;
}

.issue-button {
  background: #16703b;
  color: #fff;
  white-space: nowrap;
}

.order-form {
  margin-top: 22px;
}

.form-grid {
  display: grid;
  grid-template-columns: minmax(0, 220px) minmax(0, 1fr);
  gap: 16px;
}

.responsible-field {
  grid-column: 1 / -1;
  max-width: 456px;
}

.save-row {
  justify-content: flex-end;
  margin-top: 16px;
}

.documents {
  display: grid;
  gap: 16px;
  margin-top: 28px;
}

.document-card {
  min-width: 0;
  padding: 18px;
  border: 1px solid #e1e7ef;
  border-radius: 14px;
  background: #fbfcfe;
}

.document-header h3 {
  margin-bottom: 4px;
}

.document-header p {
  margin-bottom: 0;
  color: #607080;
  font-size: 13px;
}

.file-list {
  display: grid;
  gap: 8px;
  margin-top: 14px;
}

.file-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto auto minmax(120px, auto) 34px;
  align-items: center;
  gap: 12px;
  padding: 10px 12px;
  border: 1px solid #e1e7ef;
  border-radius: 10px;
  background: #fff;
  font-size: 12px;
}

.file-name {
  min-width: 0;
  padding: 0;
  overflow: hidden;
  background: transparent;
  color: #1f63b6;
  text-align: left;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.remove-file {
  width: 30px;
  height: 30px;
  padding: 0;
  background: #fff0f0;
  color: #b42318;
}

.upload-control {
  display: inline-flex;
  flex-direction: row;
  align-items: center;
  width: auto;
  padding: 10px 14px;
  border-radius: 10px;
  background: #eef4ff;
  color: #1f63b6;
  cursor: pointer;
}

.document-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-start;
  gap: 10px;
  margin-top: 14px;
}

.km-action-btn {
  display: inline-flex;
  align-items: center;
  padding: 10px 14px;
  border-radius: 10px;
  background: #1f63b6;
  color: #ffffff;
  font-size: 14px;
  font-weight: 700;
  text-decoration: none;
  cursor: pointer;
}

.km-action-btn:hover {
  background: #185199;
}

.km-action-btn.disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.file-links {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.km-constructor-link {
  padding: 4px 8px;
  border-radius: 8px;
  background: #eef4ff;
  color: #1f63b6;
  font-size: 12px;
  font-weight: 700;
  text-decoration: none;
  white-space: nowrap;
}

.km-constructor-link:hover {
  background: #dce9ff;
}

.km-diff-btn {
  margin-left: 8px;
  padding: 4px 9px;
  border: 1px solid #d6e4ff;
  border-radius: 8px;
  background: #eef4ff;
  color: #1f63b6;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
}

.km-diff-btn:hover {
  background: #dce9ff;
}

.upload-control.disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.upload-control input {
  display: none;
}

.restricted {
  margin-top: 14px;
  padding: 12px;
  border-radius: 10px;
  background: #f1f5f9;
  color: #607080;
}

.issued-info {
  margin-top: 22px;
  padding: 14px;
  border-radius: 12px;
  background: #eaf8ef;
  color: #16703b;
}

.order-history {
  margin-top: 24px;
  padding-top: 20px;
  border-top: 1px solid #e1e7ef;
}

.history-content {
  margin-top: 16px;
}

.history-error {
  color: #b42318;
}

.history-table-wrap {
  overflow-x: auto;
}

.history-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 13px;
  text-align: left;
}

.history-table th,
.history-table td {
  padding: 11px 12px;
  border-bottom: 1px solid #e1e7ef;
  vertical-align: top;
}

.history-table th {
  background: #f4f6f8;
  white-space: nowrap;
}

.history-table td {
  overflow-wrap: anywhere;
}

.history-more {
  margin-top: 14px;
}

@media (max-width: 1100px) {
  .orders-layout,
  .form-grid {
    grid-template-columns: 1fr;
  }

  .file-row {
    grid-template-columns: minmax(0, 1fr) auto minmax(120px, auto) 34px;
  }

  .file-row span:nth-of-type(2) {
    display: none;
  }
}

@media (max-width: 640px) {
  .orders-header,
  .editor-heading,
  .document-header {
    flex-direction: column;
    align-items: stretch;
  }

  .header-actions {
    justify-content: flex-start;
  }

  .file-row {
    grid-template-columns: minmax(0, 1fr) 34px;
  }

  .file-row span {
    display: none;
  }

  .file-row .file-links {
    grid-column: 1 / -1;
  }
}
</style>
