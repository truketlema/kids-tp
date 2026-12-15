import { useRouter } from 'vue-router'
import { clearAuthToken } from '../services/auth.js'

export function useSignOut() {
  const router = useRouter()

  function signOut() {
    clearAuthToken()
    sessionStorage.removeItem('kids-tp:child-setup-draft')
    return router.replace({ name: 'home' })
  }

  return { signOut }
}
