<template>
  <main class="assignments-page">
    <header class="page-header">
      <div>
        <h1>Поручения</h1>
        <p class="subtitle">Постановка поручений, контроль сроков и месячный анализ выполнения.</p>
      </div>
      <div class="header-actions">
        <label class="month-filter">Месяц отчёта<input v-model="month" type="month" @change="loadData" /></label>
        <button class="secondary" :disabled="loading" @click="loadData">Обновить</button>
        <button class="primary" @click="startCreating">Новое поручение</button>
      </div>
    </header>

    <BaseAlert v-if="error" type="error" :message="error" />
    <BaseAlert v-if="success" type="success" :message="success" />

    <section class="report-grid">
      <article class="metric"><span>Всего</span><strong>{{ report.total.total }}</strong></article>
      <article class="metric good"><span>Выполнено</span><strong>{{ report.total.completed }}</strong></article>
      <article class="metric"><span>В срок</span><strong>{{ report.total.completedInTime }}</strong></article>
      <article class="metric warn"><span>Не выполнено</span><strong>{{ report.total.notCompleted }}</strong></article>
      <article class="metric danger"><span>Просрочено</span><strong>{{ report.total.overdue }}</strong></article>
      <article class="metric"><span>% выполнения</span><strong>{{ report.total.completionRate }}%</strong></article>
    </section>

    <section class="layout">
      <aside class="card list">
        <div class="list-head"><h2>Список</h2><span class="counter">{{ filteredAssignments.length }}</span></div>
        <label>Фильтр
          <select v-model="filter">
            <option value="all">Все</option>
            <option value="assigned">Назначено</option>
            <option value="in_progress">В работе</option>
            <option value="overdue">Просрочено</option>
            <option value="completed">Выполнено</option>
          </select>
        </label>
        <p v-if="loading" class="muted">Загрузка...</p>
        <p v-else-if="!filteredAssignments.length" class="muted">Поручений пока нет.</p>
        <button v-for="item in filteredAssignments" :key="item.id" class="list-item" :class="{ active: item.id === form.id }" @click="selectAssignment(item)">
          <strong>{{ item.title }}</strong>
          <small v-if="item.order">Заказ {{ item.order.number || `№${item.order.id}` }} · {{ item.order.name }}</small>
          <span>{{ item.responsibleLabel || 'Без ответственного' }}<template v-if="item.coExecutors.length"> + {{ item.coExecutors.length }} доп.</template></span>
          <small>Срок: {{ formatDate(item.dueDate) }}</small>
          <i :class="['status', `status-${item.status}`]">{{ statusLabel(item.status) }}</i>
        </button>
      </aside>

      <section class="card editor">
        <h2>{{ form.id ? form.title : 'Новое поручение' }}</h2>
        <RouterLink v-if="form.order" :to="{ name: 'orders', query: { id: form.order.id } }">Заказ {{ form.order.number || `№${form.order.id}` }} · {{ form.order.name }}</RouterLink>
        <form class="form" @submit.prevent="saveAssignment">
          <label>Название<input v-model="form.title" type="text" :disabled="form.id && !form.permissions.canEdit" /></label>
          <label>Главный исполнитель
            <select v-model.number="form.responsibleId" :disabled="form.id && !form.permissions.canEdit"><option :value="null">Выберите</option><optgroup v-for="group in responsibleGroups" :key="group.department" :label="group.department"><option v-for="user in group.users" :key="user.id" :value="user.id">{{ optionLabel(user) }}</option></optgroup></select>
          </label>
          <label>Срок<input v-model="form.dueDate" type="date" :disabled="form.id && !form.permissions.canEdit" /></label>
          <label>Документ-источник
            <select v-model.number="form.documentWorkflowId" :disabled="form.id && !form.permissions.canEdit"><option :value="null">Без документа</option><option v-for="doc in documents" :key="doc.id" :value="doc.id">{{ doc.title }}</option></select>
          </label>
          <label class="wide">Доп. исполнители
            <select v-model="form.coExecutorIds" multiple :disabled="form.id && !form.permissions.canEdit"><optgroup v-for="group in coExecutorGroups" :key="group.department" :label="group.department"><option v-for="user in group.users" :key="user.id" :value="user.id">{{ optionLabel(user) }}</option></optgroup></select>
          </label>
          <label class="wide">Описание<textarea v-model="form.description" rows="3" :disabled="form.id && !form.permissions.canEdit"></textarea></label>
          <div v-if="!form.id || form.permissions.canEdit" class="actions"><button class="primary" :disabled="saving">{{ saving ? 'Сохранение...' : 'Сохранить поручение' }}</button></div>
        </form>

        <section v-if="form.id" class="panel">
          <div class="panel-head"><h3>Управление</h3><i :class="['status', `status-${form.status}`]">{{ statusLabel(form.status) }}</i></div>
          <ul v-if="form.coExecutors.length" class="co-executors">
            <li v-for="item in form.coExecutors" :key="item.id"><span>{{ item.label }} <small class="muted">— доп. исполнитель</small></span><i :class="['status', { 'status-completed': item.completedAt }]">{{ item.completedAt ? `Выполнено ${formatDateTime(item.completedAt)}` : 'Не отмечено' }}</i></li>
          </ul>
          <div class="button-row">
            <button v-if="form.permissions.canStart && form.rawStatus === 'assigned'" class="secondary" type="button" @click="startWork">В работу</button>
            <button v-if="form.permissions.canComplete && form.rawStatus !== 'completed'" class="primary" type="button" @click="completeWork">Выполнено</button>
            <button v-if="form.permissions.canCompletePart" class="primary" type="button" @click="completePart">{{ form.permissions.canComplete ? 'Часть поручения выполнена' : 'Выполнено' }}</button>
            <button v-if="form.permissions.canCancel && form.rawStatus !== 'completed' && form.rawStatus !== 'cancelled'" class="danger-button" type="button" @click="cancelWork">Отменить</button>
          </div>
        </section>

        <section v-if="form.id" class="panel">
          <div class="panel-head"><h3>История</h3><button class="secondary" type="button" @click="toggleHistory">{{ historyOpen ? 'Скрыть' : 'Показать' }}</button></div>
          <div v-if="historyOpen" class="events">
            <p v-if="!form.events.length" class="muted">История пока пустая.</p>
            <div v-for="event in form.events" :key="event.id" class="event">
              <strong>{{ eventLabel(event.eventType) }}</strong>
              <div v-if="editingEventId === event.id" class="event-edit">
                <textarea v-model="editingComment" rows="2" maxlength="4000" placeholder="Оставьте пустым для удаления комментария" :disabled="commentBusyId === event.id" @keydown.esc="cancelEditComment"></textarea>
                <div class="event-actions">
                  <button class="primary btn-xs" type="button" :disabled="commentBusyId === event.id" @click="saveEventComment(event)">{{ commentBusyId === event.id ? 'Сохранение...' : 'Сохранить' }}</button>
                  <button class="secondary btn-xs" type="button" :disabled="commentBusyId === event.id" @click="cancelEditComment">Отмена</button>
                </div>
              </div>
              <span v-else-if="event.comment" class="event-comment">{{ event.comment }}</span>
              <small>{{ formatDateTime(event.createdAt) }} · {{ event.createdByLabel || '—' }}</small>
              <div v-if="editingEventId !== event.id && (event.canEdit || (event.canDelete && event.comment))" class="event-actions">
                <button v-if="event.canEdit" class="btn-xs btn-edit" type="button" :disabled="commentBusyId === event.id" @click="startEditComment(event)">Изменить</button>
                <button v-if="event.canDelete && event.comment" class="btn-xs btn-delete" type="button" :disabled="commentBusyId === event.id" @click="removeEventComment(event)">Удалить</button>
              </div>
            </div>
          </div>
        </section>

        <section class="panel">
          <div class="panel-head"><h3>Отчёт по исполнителям</h3></div>
          <div class="report-table-wrap">
            <table class="report-table">
              <thead><tr><th>Сотрудник</th><th>Всего</th><th>Выполнено</th><th>Не выполнено</th><th>Просрочено</th><th>%</th><th title="Как дополнительный исполнитель: отмечено выполненным / всего поручений">Доп. исполнитель</th></tr></thead>
              <tbody><tr v-for="row in report.rows" :key="row.responsible"><td>{{ row.label }}</td><td>{{ row.total }}</td><td>{{ row.completed }}</td><td>{{ row.notCompleted }}</td><td>{{ row.overdue }}</td><td>{{ row.completionRate }}%</td><td>{{ row.coExecuted ? `${row.coCompleted} / ${row.coExecuted}` : '—' }}</td></tr></tbody>
            </table>
          </div>
        </section>
      </section>
    </section>
  </main>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import BaseAlert from '../ShiftTasks/BaseAlert.vue'
import { groupByDepartment, optionLabel } from '../../utils/TaskAssignments/employeeGroups.js'
import { getTaskAssignments, createTaskAssignment, updateTaskAssignment, startTaskAssignment, completeTaskAssignment, completeTaskAssignmentPart, cancelTaskAssignment, updateTaskAssignmentEventComment, deleteTaskAssignmentEventComment } from '../../services/TaskAssignments/task-assignments.service.js'

const assignments = ref([])
const users = ref([])
const documents = ref([])
const report = reactive({ total: { total: 0, completed: 0, completedInTime: 0, completedLate: 0, notCompleted: 0, overdue: 0, completionRate: 0 }, rows: [] })
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const success = ref('')
const historyOpen = ref(false)
const editingEventId = ref(null)
const editingComment = ref('')
const commentBusyId = ref(null)
const filter = ref('all')
const month = ref(new Date().toISOString().slice(0, 7))
const form = reactive(emptyAssignment())

const filteredAssignments = computed(() => filter.value === 'all' ? assignments.value : assignments.value.filter(item => item.status === filter.value || item.rawStatus === filter.value))

const coExecutorOptions = computed(() => [...users.value, ...form.coExecutors.filter(item => !users.value.some(user => user.id === item.id))].filter(user => user.id !== form.responsibleId))
const responsibleGroups = computed(() => groupByDepartment(users.value))
const coExecutorGroups = computed(() => groupByDepartment(coExecutorOptions.value))

function emptyAssignment() { return { id: null, title: '', description: '', responsibleId: null, coExecutorIds: [], coExecutors: [], documentWorkflowId: null, order: null, dueDate: new Date().toISOString().slice(0, 10), status: 'assigned', rawStatus: 'assigned', events: [], permissions: { canEdit: true, canStart: false, canComplete: false, canCancel: true, canCompletePart: false } } }
function normalize(item = {}) { return { ...emptyAssignment(), ...item, description: item.description ?? '', events: item.events ?? [], coExecutors: item.coExecutors ?? [], coExecutorIds: (item.coExecutors ?? []).map(user => user.id), permissions: { ...emptyAssignment().permissions, ...(item.permissions ?? {}) } } }
function setMessage(type, message) { error.value = type === 'error' ? message : ''; success.value = type === 'success' ? message : '' }
function startCreating() { Object.assign(form, emptyAssignment()); historyOpen.value = false; cancelEditComment(); setMessage('', '') }
function selectAssignment(item) { Object.assign(form, normalize(item)); historyOpen.value = false; cancelEditComment(); setMessage('', '') }
function toggleHistory() { historyOpen.value = !historyOpen.value; if (!historyOpen.value) cancelEditComment() }
function startEditComment(event) { editingEventId.value = event.id; editingComment.value = event.comment ?? ''; setMessage('', '') }
function cancelEditComment() { editingEventId.value = null; editingComment.value = '' }
function applyEventComment(eventId, comment) {
  const current = form.events.find(item => item.id === eventId)
  if (current) current.comment = comment
  const listEvent = assignments.value.find(item => item.id === form.id)?.events?.find(item => item.id === eventId)
  if (listEvent) listEvent.comment = comment
}
async function saveEventComment(event) {
  commentBusyId.value = event.id
  setMessage('', '')
  try {
    const updated = await updateTaskAssignmentEventComment(form.id, event.id, editingComment.value)
    applyEventComment(event.id, updated.comment ?? null)
    cancelEditComment()
    setMessage('success', updated.deleted ? 'Комментарий удалён.' : 'Комментарий обновлён.')
  } catch (e) {
    setMessage('error', errorMessage(e, 'Не удалось обновить комментарий.'))
  } finally {
    commentBusyId.value = null
  }
}
async function removeEventComment(event) {
  if (!confirm('Удалить комментарий?')) return
  commentBusyId.value = event.id
  setMessage('', '')
  try {
    await deleteTaskAssignmentEventComment(form.id, event.id)
    applyEventComment(event.id, null)
    if (editingEventId.value === event.id) cancelEditComment()
    setMessage('success', 'Комментарий удалён.')
  } catch (e) {
    setMessage('error', errorMessage(e, 'Не удалось удалить комментарий.'))
  } finally {
    commentBusyId.value = null
  }
}
async function loadData() { loading.value = true; try { const data = await getTaskAssignments(month.value); assignments.value = (data.assignments ?? []).map(normalize); users.value = data.users ?? []; documents.value = data.documents ?? []; Object.assign(report, data.report ?? report); window.dispatchEvent(new CustomEvent('app:notifications-refresh')) } catch (e) { setMessage('error', errorMessage(e, 'Не удалось загрузить поручения.')) } finally { loading.value = false } }
async function saveAssignment() { if (!form.title.trim()) return setMessage('error', 'Укажите название поручения.'); if (!form.responsibleId) return setMessage('error', 'Выберите главного исполнителя.'); saving.value = true; try { const payload = { title: form.title, description: form.description, responsibleId: form.responsibleId, coExecutorIds: form.coExecutorIds.filter(id => id !== form.responsibleId), documentWorkflowId: form.documentWorkflowId, dueDate: form.dueDate }; const saved = form.id ? await updateTaskAssignment(form.id, payload) : await createTaskAssignment(payload); Object.assign(form, normalize(saved)); await loadData(); const found = assignments.value.find(item => item.id === saved.id); if (found) selectAssignment(found); setMessage('success', 'Поручение сохранено.') } catch (e) { setMessage('error', errorMessage(e, 'Не удалось сохранить поручение.')) } finally { saving.value = false } }
async function startWork() { await action(() => startTaskAssignment(form.id), 'Поручение взято в работу.') }
async function completeWork() { const pending = form.coExecutors.filter(item => !item.completedAt).map(item => item.name); const comment = prompt(`${pending.length ? `Свою часть ещё не отметили: ${pending.join(', ')}\n` : ''}Комментарий о выполнении:`, '') ?? ''; await action(() => completeTaskAssignment(form.id, comment), 'Поручение выполнено.') }
async function completePart() { const comment = prompt('Комментарий о выполнении своей части:', ''); if (comment === null) return; const id = form.id; try { await completeTaskAssignmentPart(id, comment); await loadData(); const found = assignments.value.find(item => item.id === id); if (found) selectAssignment(found); setMessage('success', 'Ваша часть отмечена выполненной.') } catch (e) { setMessage('error', errorMessage(e, 'Не удалось выполнить действие.')) } }
async function cancelWork() { const comment = prompt('Причина отмены:', '') ?? ''; await action(() => cancelTaskAssignment(form.id, comment), 'Поручение отменено.') }
async function action(fn, message) { try { const updated = await fn(); Object.assign(form, normalize(updated)); await loadData(); const found = assignments.value.find(item => item.id === updated.id); if (found) selectAssignment(found); setMessage('success', message) } catch (e) { setMessage('error', errorMessage(e, 'Не удалось выполнить действие.')) } }
function statusLabel(status) { return { assigned: 'Назначено', in_progress: 'В работе', completed: 'Выполнено', overdue: 'Просрочено', cancelled: 'Отменено' }[status] || status }
function eventLabel(type) { return { created: 'Создание', updated: 'Обновление', started: 'В работу', completed: 'Выполнено', cancelled: 'Отменено', co_executor_done: 'Часть выполнена' }[type] || type }
function formatDate(value) { return value ? new Date(value).toLocaleDateString('ru-RU') : '—' }
function formatDateTime(value) { return value ? new Date(value).toLocaleString('ru-RU') : '—' }
function errorMessage(e, fallback) { return e?.response?.data?.message || e?.message || fallback }
onMounted(loadData)
</script>

<style scoped>
.assignments-page { width: 100%; min-width: 0; min-height: 100vh; padding: 32px; background: #f4f6f8; color: #17202a; }
.page-header, .header-actions, .list-head, .panel-head, .actions, .button-row { display: flex; align-items: center; justify-content: space-between; gap: 14px; }
.page-header { align-items: flex-start; margin-bottom: 24px; }.header-actions { flex-wrap: wrap; justify-content: flex-end; } .month-filter { width: 180px; }
h1, h2, h3, p { margin-top: 0; }.subtitle, .muted { color: #607080; }
.report-grid { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 12px; margin-bottom: 20px; }.metric { padding: 16px; border: 1px solid #e1e7ef; border-radius: 16px; background: #fff; }.metric span { display: block; color: #607080; font-size: 12px; }.metric strong { font-size: 24px; }.metric.good strong { color: #16703b; }.metric.warn strong { color: #9a5b00; }.metric.danger strong { color: #b42318; }
.layout { display: grid; grid-template-columns: minmax(280px, 360px) minmax(0, 1fr); gap: 20px; }.card { min-width: 0; padding: 20px; border: 1px solid #e1e7ef; border-radius: 18px; background: #fff; box-shadow: 0 12px 30px rgba(18,38,63,.05); }.list { align-self: start; display: grid; gap: 10px; }.counter { padding: 4px 8px; border-radius: 999px; background: #eef4ff; color: #1f63b6; font-size: 12px; font-weight: 800; }
.list-item { display: grid; gap: 6px; width: 100%; padding: 13px; border: 1px solid #e1e7ef; border-radius: 12px; background: #fff; color: inherit; text-align: left; }.list-item.active { border-color: #2f80ed; background: #eef4ff; }
.status { display: inline-flex; width: max-content; padding: 4px 8px; border-radius: 999px; background: #f1f5f9; color: #526170; font-size: 11px; font-style: normal; font-weight: 800; }.status-completed { background: #eaf8ef; color: #16703b; }.status-overdue { background: #fff0f0; color: #b42318; }.status-in_progress { background: #eef4ff; color: #1f63b6; }.status-cancelled { background: #f1f5f9; color: #526170; }
.form { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; margin-top: 16px; }.wide { grid-column: 1 / -1; } select[multiple] { min-height: 130px; }.actions, .button-row { justify-content: flex-end; margin-top: 14px; }.danger-button { background: #b42318; color: #fff; }
.co-executors { display: grid; gap: 6px; margin: 12px 0 0; padding: 0; list-style: none; }.co-executors li { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 8px 12px; border: 1px solid #e1e7ef; border-radius: 10px; background: #fff; }
.panel { margin-top: 20px; padding: 16px; border: 1px solid #e1e7ef; border-radius: 14px; background: #fbfcfe; }.events { display: grid; gap: 8px; margin-top: 12px; }.event { display: grid; gap: 5px; min-width: 0; padding: 10px 12px; border: 1px solid #e1e7ef; border-radius: 10px; background: #fff; }
.event-comment { white-space: pre-wrap; word-break: break-word; }.event-edit { display: grid; gap: 8px; }.event-edit textarea { width: 100%; box-sizing: border-box; resize: vertical; }.event-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin-top: 2px; }.btn-xs { padding: 4px 10px; border-radius: 8px; font-size: 12px; font-weight: 700; }.btn-edit { background: #eef4ff; color: #1f63b6; }.btn-delete { background: #fff0f0; color: #b42318; }
.report-table-wrap { overflow-x: auto; }.report-table { width: 100%; min-width: 650px; border-collapse: collapse; }.report-table th, .report-table td { padding: 10px; border-bottom: 1px solid #e1e7ef; text-align: left; }
@media (max-width: 1100px) { .layout, .form, .report-grid { grid-template-columns: 1fr; } .wide { grid-column: auto; } }
@media (max-width: 640px) { .page-header, .header-actions, .panel-head { flex-direction: column; align-items: stretch; } }
</style>
