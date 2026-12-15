import { ref } from 'vue'

const account = ref(null)

export function setAccount(user) {
  account.value = user && typeof user === 'object' ? user : null
}

export function clearAccount() {
  account.value = null
}

export function useAccount() {
  return { account, setAccount, clearAccount }
}
