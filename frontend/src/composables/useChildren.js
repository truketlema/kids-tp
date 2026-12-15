import { ref } from 'vue'

const children = ref(null)
let pendingNewChild = null

function sortChildren(list) {
  return [...list].sort((left, right) =>
    String(left.name || '').localeCompare(String(right.name || ''), undefined, {
      sensitivity: 'base',
    }),
  )
}

export function setChildren(list) {
  children.value = Array.isArray(list) ? sortChildren(list) : null
}

export function upsertChild(child) {
  if (!child || child.id === undefined || child.id === null) {
    return
  }

  const list = Array.isArray(children.value) ? [...children.value] : []
  const index = list.findIndex((item) => String(item.id) === String(child.id))

  if (index >= 0) {
    list[index] = { ...list[index], ...child }
  } else {
    list.push(child)
  }

  children.value = sortChildren(list)
}

export function removeChildFromList(childId) {
  if (!Array.isArray(children.value)) {
    return
  }

  children.value = children.value.filter((child) => String(child.id) !== String(childId))
}

export function clearChildren() {
  children.value = null
  pendingNewChild = null
}

export function markNewChildProfile(child) {
  pendingNewChild = child && typeof child === 'object' ? child : null
}

export function takeNewChildProfile(childId) {
  if (!pendingNewChild || String(pendingNewChild.id) !== String(childId)) {
    return null
  }

  const child = pendingNewChild
  pendingNewChild = null
  return child
}

export function useChildren() {
  return {
    children,
    setChildren,
    upsertChild,
    removeChildFromList,
    clearChildren,
    markNewChildProfile,
    takeNewChildProfile,
  }
}
