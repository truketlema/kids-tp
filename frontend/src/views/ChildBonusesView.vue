<template>
  <main class="bonus-page account-page-main">
    <div class="bonus-content">
      <nav class="bonus-breadcrumb" aria-label="Breadcrumb">
        <RouterLink to="/dashboard">Dashboard</RouterLink>
        <span aria-hidden="true">›</span>
        <RouterLink v-if="child" :to="{ name: 'child-profile', params: { childId: child.id } }">
          {{ child.name }}
        </RouterLink>
        <span aria-hidden="true">›</span>
        <strong>Responsibility Bonuses</strong>
      </nav>

      <section v-if="isLoading" class="bonus-state" role="status">Loading bonuses…</section>
      <section v-else-if="loadError" class="bonus-state bonus-error" role="alert">
        <p>{{ loadError }}</p>
        <button type="button" @click="loadData">Try again</button>
      </section>

      <template v-else-if="success">
        <section class="bonus-success">
          <span class="bonus-success-icon" aria-hidden="true"><v-icon icon="mdi-gift-outline" /></span>
          <h1>Bonus awarded</h1>
          <p>
            {{ savedBonusTitle }} for {{ child.name }}.
            New balance: {{ formatCurrency(savedBalanceEtb) }} ETB ({{ savedBalance }} TP).
          </p>
          <div class="bonus-actions">
            <RouterLink class="bonus-secondary" :to="{ name: 'child-profile', params: { childId: child.id } }">
              Back to profile
            </RouterLink>
            <button class="bonus-primary" type="button" @click="startAnother">Award another</button>
          </div>
        </section>
      </template>

      <template v-else-if="child">
        <header class="bonus-header">
          <h1>Exceptional Responsibility Bonuses</h1>
          <p>
            Reward {{ child.name }} for meaningful progress beyond daily habits.
            Current balance: {{ formatCurrency(balanceEtb) }} ETB ({{ balance }} TP).
          </p>
        </header>

        <ul class="bonus-list">
          <li v-for="bonus in bonusOptions" :key="bonus.key">
            <div class="bonus-copy">
              <strong>{{ bonus.title }}</strong>
              <small>{{ bonus.description }}</small>
              <span>+{{ bonus.tp }} TP · {{ formatCurrency(bonus.tp * conversionRate) }} ETB</span>
            </div>
            <button
              type="button"
              class="bonus-primary"
              :disabled="isSaving"
              @click="awardBonus(bonus)"
            >
              {{ isSaving && selectedBonusKey === bonus.key ? 'Saving…' : 'Award' }}
            </button>
          </li>
        </ul>

        <label class="bonus-note">
          <span>Note (optional)</span>
          <textarea
            v-model.trim="remarks"
            rows="2"
            maxlength="2000"
            placeholder="Add a note about this achievement…"
          ></textarea>
        </label>

        <p v-if="formError" class="bonus-form-error" role="alert">{{ formError }}</p>

        <div class="bonus-actions">
          <RouterLink class="bonus-secondary" :to="{ name: 'child-profile', params: { childId: child.id } }">
            Cancel
          </RouterLink>
        </div>
      </template>
    </div>
  </main>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ensureAccount } from '../composables/useAccount.js'
import { usePageActivation } from '../composables/usePageActivation.js'
import {
  addLedgerEntry,
  ApiError,
  clearAuthToken,
  fetchChildLedger,
} from '../services/auth.js'

const bonusOptions = [
  {
    key: 'week-of-responsibilities',
    title: 'Week of agreed responsibilities',
    description: 'Completed a full week of the responsibilities you agreed on together.',
    tp: 10,
  },
  {
    key: 'consistent-honesty',
    title: 'Consistent honesty',
    description: 'Showed honest communication and trustworthy choices over time.',
    tp: 8,
  },
  {
    key: 'savings-milestone',
    title: 'Savings milestone',
    description: 'Reached a meaningful savings goal or milestone.',
    tp: 12,
  },
  {
    key: 'personal-learning-goal',
    title: 'Personal learning goal',
    description: 'Finished a personal learning goal with steady effort.',
    tp: 10,
  },
  {
    key: 'accurate-financial-records',
    title: 'Accurate financial records',
    description: 'Kept clear and accurate records of spending or saving.',
    tp: 8,
  },
  {
    key: 'meaningful-personal-project',
    title: 'Meaningful personal project',
    description: 'Completed a personal project that showed real responsibility.',
    tp: 15,
  },
]

const route = useRoute()
const router = useRouter()
const childId = computed(() => String(route.params.childId))
const child = ref(null)
const profile = ref(null)
const summary = ref({ current_balance: 0 })
const remarks = ref('')
const isLoading = ref(true)
const isSaving = ref(false)
const loadError = ref('')
const formError = ref('')
const success = ref(false)
const savedBalance = ref(0)
const savedBonusTitle = ref('')
const selectedBonusKey = ref('')

const conversionRate = computed(() => {
  const rate = Number(profile.value?.family?.conversion_rate)
  return Number.isFinite(rate) && rate > 0 ? rate : 10
})
const balance = computed(() => Number(summary.value.current_balance || 0))
const balanceEtb = computed(() => balance.value * conversionRate.value)
const savedBalanceEtb = computed(() => savedBalance.value * conversionRate.value)

function formatCurrency(value) {
  return new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 }).format(Number(value) || 0)
}

async function loadData({ background = false } = {}) {
  const hasExistingData = Boolean(child.value)

  if (!background || !hasExistingData) {
    isLoading.value = true
  }

  loadError.value = ''

  try {
    const [user, childResult] = await Promise.all([
      ensureAccount(),
      fetchChildLedger(childId.value),
    ])

    profile.value = user
    child.value = childResult.child
    summary.value = childResult.summary
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) {
      clearAuthToken()
      await router.replace({ name: 'login' })
      return
    }

    if (background && hasExistingData) {
      console.error('Unable to refresh bonuses in the background.', error)
    } else {
      loadError.value = error instanceof Error ? error.message : 'Unable to load bonuses.'
    }
  } finally {
    isLoading.value = false
  }
}

async function awardBonus(bonus) {
  isSaving.value = true
  selectedBonusKey.value = bonus.key
  formError.value = ''

  try {
    const result = await addLedgerEntry(childId.value, {
      type: 'bonus',
      tp_amount: bonus.tp,
      remarks: remarks.value
        ? `${bonus.title}. ${remarks.value}`
        : bonus.title,
    })

    savedBalance.value = result.current_balance
    savedBonusTitle.value = bonus.title
    summary.value.current_balance = result.current_balance
    success.value = true
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) {
      clearAuthToken()
      await router.replace({ name: 'login' })
      return
    }

    formError.value = error instanceof Error ? error.message : 'Unable to award this bonus.'
  } finally {
    isSaving.value = false
    selectedBonusKey.value = ''
  }
}

function startAnother() {
  success.value = false
  remarks.value = ''
  formError.value = ''
}

usePageActivation(
  () => loadData(),
  () => loadData({ background: true }),
)
</script>

<style scoped>
.bonus-page {
  display: flex;
  flex-direction: column;
  align-items: center;
  min-height: 100vh;
  min-height: 100dvh;
  background: var(--app-page-background);
  color: var(--color-text);
}

.bonus-content {
  width: min(100%, 760px);
  margin-inline: auto;
  padding: 20px 24px 44px;
}

.bonus-breadcrumb {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 16px;
  color: var(--color-text-muted);
  font-size: 12px;
}

.bonus-breadcrumb a {
  color: var(--color-primary);
  text-decoration: none;
}

.bonus-header h1,
.bonus-success h1 {
  margin: 0 0 8px;
  font-size: 22px;
}

.bonus-header p,
.bonus-success p {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 13px;
  line-height: 1.5;
}

.bonus-list {
  display: grid;
  gap: 10px;
  margin: 18px 0;
  padding: 0;
  list-style: none;
}

.bonus-list li {
  display: flex;
  gap: 12px;
  align-items: center;
  justify-content: space-between;
  padding: 14px;
  border: 1px solid var(--color-border-strong);
  border-radius: 14px;
  background: var(--color-surface);
}

.bonus-copy {
  display: grid;
  gap: 4px;
}

.bonus-copy strong {
  font-size: 14px;
}

.bonus-copy small,
.bonus-copy span {
  color: var(--color-text-muted);
  font-size: 12px;
}

.bonus-note {
  display: grid;
  gap: 6px;
  margin-bottom: 14px;
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 700;
}

.bonus-note textarea {
  width: 100%;
  min-height: 40px;
  padding: 8px 10px;
  border: 1px solid var(--color-border-strong);
  border-radius: 8px;
  background: var(--color-input);
  color: var(--color-text);
  font: inherit;
}

.bonus-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
}

.bonus-primary,
.bonus-secondary {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 38px;
  padding: 0 14px;
  border: 0;
  border-radius: 999px;
  font: inherit;
  font-size: 12px;
  font-weight: 800;
  text-decoration: none;
  cursor: pointer;
}

.bonus-primary {
  background: var(--color-primary);
  color: var(--color-on-primary);
}

.bonus-primary:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.bonus-secondary {
  border: 1px solid var(--color-border-strong);
  background: var(--color-surface);
  color: var(--color-primary);
}

.bonus-state,
.bonus-success {
  margin-top: 40px;
  padding: 28px;
  border: 1px solid var(--color-border-strong);
  border-radius: 16px;
  background: var(--color-surface);
  text-align: center;
}

.bonus-success {
  display: grid;
  justify-items: center;
  gap: 12px;
}

.bonus-success-icon {
  display: grid;
  place-items: center;
  width: 56px;
  height: 56px;
  border-radius: 50%;
  background: var(--color-chip);
  color: var(--color-primary);
  font-size: 28px;
}

.bonus-error,
.bonus-form-error {
  color: var(--color-danger);
}

.bonus-form-error {
  margin: 0 0 10px;
  font-size: 12px;
}

@media (max-width: 640px) {
  .bonus-list li {
    flex-direction: column;
    align-items: stretch;
  }

  .bonus-list .bonus-primary {
    width: 100%;
  }
}
</style>
