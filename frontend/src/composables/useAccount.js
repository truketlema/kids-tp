import { ref } from 'vue'
import { getCurrentUser } from '../services/auth.js'

const account = ref(null)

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
