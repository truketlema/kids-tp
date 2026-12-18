import { useRouter } from 'vue-router'
import { clearAuthToken } from '../services/auth.js'

export function useSignOut() {
  const router = useRouter()

  async function signOut() {
    sessionStorage.removeItem('kids-tp:child-setup-draft')
    // Leave auth pages first so KeepAlive remount does not reactivate them.
    await router.replace({ name: 'home' })
    clearAuthToken()
  }

  return { signOut }
}
