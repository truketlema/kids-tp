import { ref } from 'vue'
import {
  fetchNotifications,
  fetchUnreadNotificationCount,
  getAuthToken,
  getBootstrapRequest,
} from '../services/auth.js'

const unreadCount = ref(0)
let pendingLoad = null
let unreadUpdatedAt = 0

export function setUnreadNotificationCount(count) {
  unreadCount.value = Math.max(0, Number(count) || 0)
  unreadUpdatedAt = Date.now()
}

export function clearUnreadNotifications() {
  unreadCount.value = 0
  pendingLoad = null
  unreadUpdatedAt = 0
}

export async function loadNotificationInbox() {
  if (!getAuthToken()) {
    unreadCount.value = 0
    return {
      notifications: [],
      unread_count: 0,
    }
  }

  if (pendingLoad) {
    return pendingLoad
  }

  pendingLoad = fetchNotifications()
    .then((result) => {
      setUnreadNotificationCount(result.unread_count)
      return result
    })
    .finally(() => {
      pendingLoad = null
    })

  return pendingLoad
}

export async function refreshUnreadNotifications({ force = false } = {}) {
  if (!getAuthToken()) {
    unreadCount.value = 0
    return 0
  }

  if (!force) {
    const pendingBootstrap = getBootstrapRequest()
    if (pendingBootstrap) {
      try {
        await pendingBootstrap
        return unreadCount.value
      } catch {
        // Fall through to the dedicated unread-count request.
      }
    }

    if (Date.now() - unreadUpdatedAt < 2_000) {
      return unreadCount.value
    }
  }

  try {
    const result = await fetchUnreadNotificationCount()
    setUnreadNotificationCount(result.unread_count)
  } catch {
    return unreadCount.value
  }

  return unreadCount.value
}

export function useNotifications() {
  return {
    unreadCount,
    loadNotificationInbox,
    refreshUnreadNotifications,
    setUnreadNotificationCount,
    clearUnreadNotifications,
  }
}
