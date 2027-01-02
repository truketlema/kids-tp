import { clearAccount, setAccount } from '../composables/useAccount.js'
import { clearChildren, setChildren } from '../composables/useChildren.js'

const API_BASE_URL = (import.meta.env.VITE_API_BASE_URL || '/api').replace(/\/+$/, '')
const TOKEN_STORAGE_KEY = 'kids-tp-token'
const BOOTSTRAP_STORAGE_KEY = 'kids-tp-bootstrap'
const API_READ_CACHE_TTL_MS = 15_000
const apiReadCache = new Map()
let apiReadCacheVersion = 0
let currentUserRequest = null
let bootstrapRequest = null

export class ApiError extends Error {
  constructor(message, status) {
    super(message)
    this.name = 'ApiError'
    this.status = status
  }
}

export function getAuthToken() {
  return localStorage.getItem(TOKEN_STORAGE_KEY) || sessionStorage.getItem(TOKEN_STORAGE_KEY)
}

export function clearAuthToken() {
  const hadToken = Boolean(getAuthToken())

  localStorage.removeItem(TOKEN_STORAGE_KEY)
  sessionStorage.removeItem(TOKEN_STORAGE_KEY)
  currentUserRequest = null
  bootstrapRequest = null
  clearAccount()
  clearChildren()
  clearApiReadCache()
  clearCachedBootstrap()

  if (hadToken && typeof window !== 'undefined') {
    window.dispatchEvent(new Event('kids-tp:auth-cleared'))
  }
}

export function notifyNotificationsChanged() {
  if (typeof window !== 'undefined') {
    window.dispatchEvent(new Event('kids-tp:notifications-changed'))
  }
}

function clearApiReadCache() {
  apiReadCache.clear()
  apiReadCacheVersion += 1
}

function getCachedApiResponse(cacheKey) {
  const cached = apiReadCache.get(cacheKey)

  if (!cached) {
    return null
  }

  if (Date.now() - cached.cachedAt >= API_READ_CACHE_TTL_MS) {
    apiReadCache.delete(cacheKey)
    return null
  }

  return structuredClone(cached.data)
}

async function request(
  endpoint,
  { method = 'GET', payload, authenticated = false, bypassCache = false } = {},
) {
  const headers = {
    Accept: 'application/json',
  }
  const options = { method, headers }

  if (payload !== undefined) {
    headers['Content-Type'] = 'application/json'
    options.body = JSON.stringify(payload)
  }

  let cacheKey = null
  const cacheVersion = apiReadCacheVersion

  if (authenticated) {
    const token = getAuthToken()

    if (!token) {
      throw new ApiError('You need to sign in to continue.', 401)
    }

    headers.Authorization = `Bearer ${token}`

    if (method === 'GET') {
      cacheKey = `${token}:${endpoint}`
      const cachedResponse = bypassCache ? null : getCachedApiResponse(cacheKey)

      if (cachedResponse) {
        return cachedResponse
      }
    }
  }

  let response

  try {
    response = await fetch(`${API_BASE_URL}${endpoint}`, options)
  } catch (error) {
    if (error instanceof TypeError) {
      throw new Error('Unable to reach the API. Make sure the Laravel server is running.', {
        cause: error,
      })
    }

    throw error
  }

  const responseBody = await response.text()
  let data

  if (responseBody) {
    try {
      data = JSON.parse(responseBody)
    } catch {
      throw new ApiError(
        `The API returned an unreadable response (HTTP ${response.status}). Check that the Laravel server is configured and inspect its logs.`,
        response.status,
      )
    }
  }

  if (!data || typeof data !== 'object') {
    const message = response.ok
      ? 'The API returned an empty or invalid response.'
      : `The API returned an empty response (HTTP ${response.status}). Check that the Laravel server is configured and inspect its logs.`

    throw new ApiError(message, response.status)
  }

  if (!response.ok) {
    const validationMessages = Object.values(data.errors ?? {})
      .flat()
      .filter((message) => typeof message === 'string')
    const serverMessage = typeof data.message === 'string' ? data.message : ''

    throw new ApiError(
      validationMessages.join(' ') ||
      serverMessage ||
      `The API request failed with status ${response.status}.`,
      response.status,
    )
  }

  if (method === 'GET' && cacheKey && cacheVersion === apiReadCacheVersion) {
    apiReadCache.set(cacheKey, {
      data: structuredClone(data),
      cachedAt: Date.now(),
    })
  } else if (method !== 'GET') {
    clearApiReadCache()
    clearCachedBootstrap()
    if (authenticated) {
      notifyNotificationsChanged()
    }
  }

  return data
}

async function authenticate(endpoint, payload, remember = true) {
  const data = await request(endpoint, {
    method: 'POST',
    payload,
  })

  if (typeof data.token !== 'string' || data.token.length === 0) {
    throw new Error('The API response did not include an authentication token.')
  }

  clearAuthToken()
  const storage = remember ? localStorage : sessionStorage
  storage.setItem(TOKEN_STORAGE_KEY, data.token)

  if (data.user && Array.isArray(data.children)) {
    applyBootstrap(data, data.token)
  }

  return data
}

export function registerAccount(payload) {
  return authenticate('/register', payload)
}

export function loginAccount(payload, remember = false) {
  return authenticate('/login', payload, remember)
}

function rememberCachedGet(endpoint, data) {
  const token = getAuthToken()
  if (!token) {
    return
  }

  apiReadCache.set(`${token}:${endpoint}`, {
    data: structuredClone(data),
    cachedAt: Date.now(),
  })
}

function clearCachedBootstrap() {
  if (typeof sessionStorage !== 'undefined') {
    sessionStorage.removeItem(BOOTSTRAP_STORAGE_KEY)
  }
}

function persistBootstrap(token, data) {
  if (typeof sessionStorage === 'undefined') {
    return
  }

  sessionStorage.setItem(BOOTSTRAP_STORAGE_KEY, JSON.stringify({
    token,
    user: data.user,
    children: data.children,
    unread_count: data.unread_count,
  }))
}

function applyBootstrap(data, token, { persist = true } = {}) {
  if (!data?.user || !Array.isArray(data.children)) {
    return data
  }

  setAccount(data.user)
  setChildren(data.children)
  rememberCachedGet('/user', data.user)
  rememberCachedGet('/children', { children: data.children })

  if (persist) {
    persistBootstrap(token, data)
  }

  return data
}

export function hydrateCachedSession() {
  const token = getAuthToken()

  if (!token || typeof sessionStorage === 'undefined') {
    return null
  }

  try {
    const cached = JSON.parse(sessionStorage.getItem(BOOTSTRAP_STORAGE_KEY) || 'null')

    if (!cached || cached.token !== token || !cached.user || !Array.isArray(cached.children)) {
      return null
    }

    return applyBootstrap(cached, token, { persist: false })
  } catch {
    clearCachedBootstrap()
    return null
  }
}

export function getBootstrapRequest() {
  return bootstrapRequest
}

export function fetchBootstrap({ bypassCache = false } = {}) {
  if (!bypassCache && bootstrapRequest) {
    return bootstrapRequest
  }

  const token = getAuthToken()
  const pending = request('/bootstrap', { authenticated: true, bypassCache })
    .then((data) => {
      if (getAuthToken() === token) {
        applyBootstrap(data, token)
      }

      return data
    })
    .finally(() => {
      if (bootstrapRequest === pending) {
        bootstrapRequest = null
      }
    })

  if (!bypassCache) {
    bootstrapRequest = pending
  }

  return pending
}

export function getCurrentUser({ bypassCache = false } = {}) {
  if (!bypassCache && currentUserRequest) {
    return currentUserRequest
  }

  const token = getAuthToken()
  const pending = request('/user', { authenticated: true, bypassCache })
    .then((user) => {
      if (getAuthToken() === token) {
        setAccount(user)
      }

      return user
    })
    .finally(() => {
      if (currentUserRequest === pending) {
        currentUserRequest = null
      }
    })

  if (!bypassCache) {
    currentUserRequest = pending
  }

  return pending
}

export function updateProfile(payload) {
  return request('/user/profile', {
    method: 'PATCH',
    payload,
    authenticated: true,
  })
}

export function verifyEmailChange(code) {
  return request('/user/email/verify', {
    method: 'POST',
    payload: { code },
    authenticated: true,
  })
}

export function changePassword(payload) {
  return request('/user/password', {
    method: 'POST',
    payload,
    authenticated: true,
  })
}

export function deleteAccount(password) {
  return request('/user', {
    method: 'DELETE',
    payload: { password },
    authenticated: true,
  })
}

export function fetchNotificationPreferences() {
  return request('/user/notification-preferences', { authenticated: true })
}

export function updateNotificationPreferences(payload) {
  return request('/user/notification-preferences', {
    method: 'PATCH',
    payload,
    authenticated: true,
  })
}

export function fetchNotifications() {
  return request('/notifications', { authenticated: true, bypassCache: true })
}

export function fetchUnreadNotificationCount() {
  return request('/notifications/unread-count', { authenticated: true, bypassCache: true })
}

export function markNotificationRead(notificationId) {
  return request(`/notifications/${encodeURIComponent(notificationId)}/read`, {
    method: 'PATCH',
    authenticated: true,
  })
}

export function markAllNotificationsRead() {
  return request('/notifications/read-all', {
    method: 'PATCH',
    authenticated: true,
  })
}

export function fetchChildren({ bypassCache = false } = {}) {
  return request('/children', { authenticated: true, bypassCache })
}

export function fetchChildLedger(childId, { bypassCache = false } = {}) {
  return request(`/children/${encodeURIComponent(childId)}/ledger`, {
    authenticated: true,
    bypassCache,
  })
}

export function fetchFamilyLedger(filters = {}, { bypassCache = false } = {}) {
  const query = new URLSearchParams()
  if (filters.type) query.set('type', filters.type)
  if (filters.childId) query.set('child_id', filters.childId)
  const suffix = query.size ? `?${query.toString()}` : ''

  return request(`/ledger${suffix}`, { authenticated: true, bypassCache })
}

export function addLedgerEntry(childId, payload) {
  return request(`/children/${encodeURIComponent(childId)}/ledger`, {
    method: 'POST',
    payload,
    authenticated: true,
  })
}

export function addLedgerEntries(childId, payload) {
  return request(`/children/${encodeURIComponent(childId)}/ledger/batch`, {
    method: 'POST',
    payload,
    authenticated: true,
  })
}

export function fetchCategories({ bypassCache = false } = {}) {
  return request('/categories', { authenticated: true, bypassCache })
}

export function addCategory(payload) {
  return request('/categories', {
    method: 'POST',
    payload,
    authenticated: true,
  })
}

export function deleteCategory(categoryId) {
  return request(`/categories/${encodeURIComponent(categoryId)}`, {
    method: 'DELETE',
    authenticated: true,
  })
}

export function addCategoryActivity(categoryId, payload) {
  return request(`/categories/${encodeURIComponent(categoryId)}/activities`, {
    method: 'POST',
    payload,
    authenticated: true,
  })
}

export function updateActivity(activityId, payload) {
  return request(`/activities/${encodeURIComponent(activityId)}`, {
    method: 'PATCH',
    payload,
    authenticated: true,
  })
}

export function assignChildActivity(childId, activityId, payload) {
  return request(
    `/children/${encodeURIComponent(childId)}/activities/${encodeURIComponent(activityId)}`,
    {
      method: 'POST',
      payload,
      authenticated: true,
    },
  )
}

export function updateChildActivityTp(childId, activityId, payload) {
  return request(
    `/children/${encodeURIComponent(childId)}/activities/${encodeURIComponent(activityId)}`,
    {
      method: 'PATCH',
      payload,
      authenticated: true,
    },
  )
}

export function deleteActivity(activityId) {
  return request(`/activities/${encodeURIComponent(activityId)}`, {
    method: 'DELETE',
    authenticated: true,
  })
}

export function addChild(payload) {
  return request('/children', {
    method: 'POST',
    payload,
    authenticated: true,
  })
}

export function updateFamily(payload) {
  return request('/family', {
    method: 'PATCH',
    payload,
    authenticated: true,
  })
}

export function inviteParent(email) {
  return request('/family/invitations', {
    method: 'POST',
    payload: { email },
    authenticated: true,
  })
}

export function getFamilyInvitation(token) {
  return request(`/invitations/${encodeURIComponent(token)}`)
}

export function acceptFamilyInvitation(payload) {
  return authenticate('/invitations/accept', payload)
}

export function updateChild(childId, payload) {
  return request(`/children/${encodeURIComponent(childId)}`, {
    method: 'PATCH',
    payload,
    authenticated: true,
  })
}

export function removeChild(childId) {
  return request(`/children/${encodeURIComponent(childId)}`, {
    method: 'DELETE',
    authenticated: true,
  })
}

export function updateChildAllocation(childId, allocation) {
  return request(`/children/${encodeURIComponent(childId)}/allocation`, {
    method: 'PATCH',
    payload: { allocation },
    authenticated: true,
  })
}
