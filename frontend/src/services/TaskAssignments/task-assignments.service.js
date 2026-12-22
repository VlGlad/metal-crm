import { http } from '../http'

export async function getTaskAssignments(month = '') { const { data } = await http.get('/task-assignments', { params: month ? { month } : {} }); return data }
export async function createTaskAssignment(payload) { const { data } = await http.post('/task-assignments', payload); return data }
export async function updateTaskAssignment(id, payload) { const { data } = await http.put(`/task-assignments/${id}`, payload); return data }
export async function startTaskAssignment(id) { const { data } = await http.post(`/task-assignments/${id}/start`); return data }
export async function completeTaskAssignment(id, comment = '') { const { data } = await http.post(`/task-assignments/${id}/complete`, { comment }); return data }
export async function completeTaskAssignmentPart(id, comment = '') { const { data } = await http.post(`/task-assignments/${id}/complete-part`, { comment }); return data }
export async function cancelTaskAssignment(id, comment = '') { const { data } = await http.post(`/task-assignments/${id}/cancel`, { comment }); return data }
export async function updateTaskAssignmentEventComment(id, eventId, comment) { const { data } = await http.put(`/task-assignments/${id}/events/${eventId}`, { comment }); return data }
export async function deleteTaskAssignmentEventComment(id, eventId) { const { data } = await http.delete(`/task-assignments/${id}/events/${eventId}`); return data }