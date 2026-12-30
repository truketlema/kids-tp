import { ref } from 'vue'
import { fetchNotifications, fetchUnreadNotificationCount, getAuthToken } from '../services/auth.js'

const unreadCount = ref(0)
let pendingLoad = null

export function setUnreadNotificationCount(count) {
  unreadCount.value = Math.max(0, Number(count) || 0)
}

export function clearUnreadNotifications() {
  unreadCount.value = 0
  pendingLoad = null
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

export async function refreshUnreadNotifications() {
  if (!getAuthToken()) {
    unreadCount.value = 0
    return 0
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
