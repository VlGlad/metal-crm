import { http } from '../http'

export async function getParts(q = '') {
  const { data } = await http.get('/parts', {
    params: q ? { q } : {}
  })
  return data
}

export async function listOrderKms(orderId) {
  const { data } = await http.get(`/orders/${orderId}/kms`)
  return data
}

export async function getOrderKm(orderId, kmId) {
  const { data } = await http.get(`/orders/${orderId}/kms/${kmId}`)
  return data
}

export async function createOrderKm(orderId, title, items) {
  const { data } = await http.post(`/orders/${orderId}/kms`, { title, items })
  return data
}

export async function saveOrderKm(orderId, kmId, title, items) {
  const { data } = await http.put(`/orders/${orderId}/kms/${kmId}`, { title, items })
  return data
}

export async function deleteOrderKm(orderId, kmId) {
  const { data } = await http.delete(`/orders/${orderId}/kms/${kmId}`)
  return data
}

export async function getOrderKmChanges(orderId, kmId) {
  const { data } = await http.get(`/orders/${orderId}/kms/${kmId}/changes`)
  return data
}

export async function getOrderKmChangeDetail(orderId, logId) {
  const { data } = await http.get(`/orders/${orderId}/km/changes/${logId}`)
  return data
}
