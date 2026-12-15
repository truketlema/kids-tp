import { ref } from 'vue'
import { getCurrentUser } from '../services/auth.js'

const account = ref(null)
let newFamilyDashboard = false

function hasFamilyDetails(user) {
  const family = user?.family

  return Boolean(family)
    && family.conversion_rate !== undefined
    && family.conversion_rate !== null
    && family.daily_deduction_cap !== undefined
    && family.daily_deduction_cap !== null
    && Array.isArray(family.users)
}

export function setAccount(user) {
  account.value = user && typeof user === 'object' ? user : null
}

export function clearAccount() {
  account.value = null
  newFamilyDashboard = false
}

export function markNewFamilyDashboard() {
  newFamilyDashboard = true
}

export function takeNewFamilyDashboard() {
  const pending = newFamilyDashboard
  newFamilyDashboard = false
  return pending
}

export async function ensureAccount() {
  if (hasFamilyDetails(account.value)) {
    return account.value
  }

  return getCurrentUser()
}

export function useAccount() {
  return { account, setAccount, clearAccount, ensureAccount }
}
