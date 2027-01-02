<template>
  <main class="trust-points-page account-page-main">
    <div class="trust-points-content">
      <nav class="trust-points-breadcrumb" aria-label="Breadcrumb">
        <RouterLink to="/dashboard">Dashboard</RouterLink>
        <span aria-hidden="true">›</span>
        <RouterLink v-if="child" :to="{ name: 'child-profile', params: { childId: child.id } }">
          {{ child.name }}
        </RouterLink>
        <span aria-hidden="true">›</span>
        <strong>Trust Points</strong>
      </nav>

      <section v-if="isLoading" class="trust-points-state" role="status">Loading Trust Points…</section>
      <section v-else-if="loadError" class="trust-points-state trust-points-error" role="alert">
        <p>{{ loadError }}</p>
        <button type="button" @click="loadData">Try again</button>
      </section>

      <template v-else-if="success">
        <section class="trust-points-success">
          <span class="trust-points-success-icon" aria-hidden="true"><v-icon icon="mdi-check-circle-outline" /></span>
          <h1>Trust Points saved</h1>
          <p>
            Recorded {{ savedCount }} update{{ savedCount === 1 ? '' : 's' }} for {{ child.name }}.
          </p>

          <section class="trust-points-summary trust-points-success-summary" aria-label="Saved Trust Points summary">
            <h2>Summary</h2>
            <div class="trust-points-summary-award">
              <span>Awards</span>
              <strong>+{{ savedSummary.earnedTotal }} TP</strong>
            </div>
            <div class="trust-points-summary-deduct">
              <span>Deductions</span>
              <strong>−{{ savedSummary.deductedTotal }} TP</strong>
            </div>
            <div>
              <span>Net change</span>
              <strong :class="savedSummary.netTotal < 0 ? 'trust-points-amount-deduct' : 'trust-points-amount-award'">
                {{ savedSummary.netTotal >= 0 ? '+' : '' }}{{ savedSummary.netTotal }} TP
              </strong>
            </div>
            <div>
              <span>Previous balance</span>
              <strong>{{ formatCurrency(savedSummary.previousBalanceEtb) }} ETB</strong>
            </div>
            <div class="trust-points-new-balance">
              <span>New balance</span>
              <strong>{{ formatCurrency(savedBalanceEtb) }} ETB ({{ savedBalance }} TP)</strong>
            </div>
          </section>

          <div class="trust-points-actions">
            <RouterLink class="trust-points-secondary" :to="{ name: 'child-profile', params: { childId: child.id } }">
              Back to profile
            </RouterLink>
            <button class="trust-points-primary" type="button" @click="startAnother">Record more</button>
          </div>
        </section>
      </template>

      <template v-else-if="child">
        <header class="trust-points-header">
          <h1>Trust Points</h1>
          <p>
            Mark what {{ child.name }} completed. Incomplete activities can be confirmed for deduction.
            Current balance: {{ formatCurrency(balanceEtb) }} ETB ({{ balance }} TP).
          </p>
        </header>

        <p v-if="!eligibleCategories.length" class="trust-points-empty" role="status">
          No activities are assigned to {{ child.name }} yet.
          <RouterLink :to="{ name: 'child-activities', params: { childId: child.id } }">Assign activities</RouterLink>
          before recording Trust Points.
        </p>

        <template v-else>
          <label class="trust-points-category">
            <span>Category</span>
            <select v-model="categoryId">
              <option value="all">All categories</option>
              <option v-for="category in eligibleCategories" :key="category.id" :value="String(category.id)">
                {{ category.name }}
              </option>
            </select>
          </label>

          <section class="trust-points-panel trust-points-award">
            <header>
              <div class="trust-points-panel-heading">
                <span class="trust-points-badge trust-points-badge-award" aria-hidden="true">
                  <v-icon icon="mdi-plus-circle" />
                </span>
                <div>
                  <h2>Awards · completed</h2>
                  <p>Checked activities add Trust Points.</p>
                </div>
              </div>
              <button type="button" @click="toggleVisibleCompleted">
                {{ allVisibleCompleted ? 'Clear visible' : 'Select visible' }}
              </button>
            </header>
            <ul class="trust-points-list">
              <li v-for="activity in visibleActivities" :key="activity.id">
                <label
                  class="trust-points-row trust-points-row-award"
                  :class="{ 'is-selected': completedIds.includes(String(activity.id)) }"
                >
                  <input
                    v-model="completedIds"
                    type="checkbox"
                    :value="String(activity.id)"
                  />
                  <span class="trust-points-activity-copy">
                    <strong>{{ activity.title }}</strong>
                    <small>{{ activity.categoryName }}</small>
                  </span>
                  <span class="trust-points-amount trust-points-amount-award">
                    +{{ effectiveActivityTp(activity) }} TP
                  </span>
                </label>
              </li>
            </ul>
          </section>

          <section v-if="incompleteActivities.length" class="trust-points-panel trust-points-deduct">
            <header>
              <div class="trust-points-panel-heading">
                <span class="trust-points-badge trust-points-badge-deduct" aria-hidden="true">
                  <v-icon icon="mdi-minus-circle" />
                </span>
                <div>
                  <h2>Deductions · incomplete</h2>
                  <p>Confirm which incomplete activities should lose Trust Points.</p>
                </div>
              </div>
            </header>
            <ul class="trust-points-list">
              <li v-for="activity in incompleteActivities" :key="`incomplete-${activity.id}`">
                <label
                  class="trust-points-row trust-points-row-deduct"
                  :class="{
                    'is-selected': deductionIds.includes(String(activity.id)),
                    'is-disabled': !Number(activity.suggested_deduction),
                  }"
                >
                  <input
                    v-model="deductionIds"
                    type="checkbox"
                    :value="String(activity.id)"
                    :disabled="!Number(activity.suggested_deduction)"
                  />
                  <span class="trust-points-activity-copy">
                    <strong>{{ activity.title }}</strong>
                    <small>{{ activity.categoryName }}</small>
                  </span>
                  <span
                    class="trust-points-amount"
                    :class="Number(activity.suggested_deduction) ? 'trust-points-amount-deduct' : 'trust-points-amount-muted'"
                  >
                    {{ Number(activity.suggested_deduction) ? `−${activity.suggested_deduction} TP` : 'No deduction' }}
                  </span>
                </label>
              </li>
            </ul>
          </section>

          <section class="trust-points-summary">
            <h2>Summary</h2>
            <div class="trust-points-summary-award">
              <span>Awards</span>
              <strong>+{{ earnedTotal }} TP</strong>
            </div>
            <div class="trust-points-summary-deduct">
              <span>Deductions</span>
              <strong>−{{ deductedTotal }} TP</strong>
            </div>
            <div>
              <span>Net change</span>
              <strong :class="netTotal < 0 ? 'trust-points-amount-deduct' : 'trust-points-amount-award'">
                {{ netTotal >= 0 ? '+' : '' }}{{ netTotal }} TP
              </strong>
            </div>
            <div class="trust-points-new-balance">
              <span>New balance</span>
              <strong>{{ formatCurrency((balance + netTotal) * conversionRate) }} ETB</strong>
            </div>
            <p class="trust-points-cap">
              Daily deduction limit: {{ summary.deducted_today }} / {{ familyCap }} TP used today.
              Remaining: {{ remainingCap }} TP.
            </p>
          </section>

          <label class="trust-points-note">
            <span>Note (optional)</span>
            <textarea v-model.trim="remarks" rows="2" maxlength="2000" placeholder="Add context for this Trust Points update…"></textarea>
          </label>

          <p v-if="formError" class="trust-points-form-error" role="alert">{{ formError }}</p>

          <div class="trust-points-actions">
            <RouterLink class="trust-points-secondary" :to="{ name: 'child-profile', params: { childId: child.id } }">
              Cancel
            </RouterLink>
            <button
              class="trust-points-primary"
              type="button"
              :disabled="isSaving || (!completedActivities.length && !deductionActivities.length)"
              @click="submit"
            >
              {{ isSaving ? 'Saving…' : 'Save Trust Points' }}
            </button>
          </div>
        </template>
      </template>
    </div>
  </main>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ensureAccount } from '../composables/useAccount.js'
import { useChildren } from '../composables/useChildren.js'
import { usePageActivation } from '../composables/usePageActivation.js'
import {
  addLedgerEntries,
  ApiError,
  clearAuthToken,
  fetchCategories,
  fetchChildLedger,
} from '../services/auth.js'

const route = useRoute()
const router = useRouter()
const { children: sharedChildren } = useChildren()
const childId = computed(() => String(route.params.childId))
const cachedChild = Array.isArray(sharedChildren.value)
  ? sharedChildren.value.find((item) => String(item.id) === String(route.params.childId)) || null
  : null
const child = ref(cachedChild)
const profile = ref(null)
const categories = ref([])
const summary = ref({ current_balance: 0, deducted_today: 0 })
const categoryId = ref('all')
const completedIds = ref([])
const deductionIds = ref([])
const remarks = ref('')
const isLoading = ref(true)
const isSaving = ref(false)
const loadError = ref('')
const formError = ref('')
const success = ref(false)
const savedBalance = ref(0)
const savedCount = ref(0)
const savedSummary = ref({
  earnedTotal: 0,
  deductedTotal: 0,
  netTotal: 0,
  previousBalanceEtb: 0,
})

const eligibleCategories = computed(() => categories.value
  .map((category) => ({
    ...category,
    activities: category.activities
      .filter((activity) =>
        Array.isArray(activity.child_ids)
        && activity.child_ids.some((id) => String(id) === childId.value),
      )
      .map((activity) => ({
        ...activity,
        categoryName: category.name,
      })),
  }))
  .filter((category) => category.activities.length))

const allAssignedActivities = computed(() =>
  eligibleCategories.value.flatMap((category) => category.activities),
)

const visibleActivities = computed(() => {
  if (categoryId.value === 'all') {
    return allAssignedActivities.value
  }

  return eligibleCategories.value.find((category) => String(category.id) === categoryId.value)?.activities || []
})

const completedActivities = computed(() =>
  allAssignedActivities.value.filter((activity) => completedIds.value.includes(String(activity.id))),
)

const incompleteActivities = computed(() =>
  allAssignedActivities.value.filter((activity) => !completedIds.value.includes(String(activity.id))),
)

const deductionActivities = computed(() =>
  incompleteActivities.value.filter((activity) => deductionIds.value.includes(String(activity.id))),
)

const allVisibleCompleted = computed(() =>
  visibleActivities.value.length > 0
  && visibleActivities.value.every((activity) => completedIds.value.includes(String(activity.id))),
)

const conversionRate = computed(() => {
  const rate = Number(profile.value?.family?.conversion_rate)
  return Number.isFinite(rate) && rate > 0 ? rate : 10
})
const balance = computed(() => Number(summary.value.current_balance || 0))
const balanceEtb = computed(() => balance.value * conversionRate.value)
const savedBalanceEtb = computed(() => savedBalance.value * conversionRate.value)
const familyCap = computed(() => Number(profile.value?.family?.daily_deduction_cap || 0))
const remainingCap = computed(() => Math.max(0, familyCap.value - Number(summary.value.deducted_today || 0)))

function effectiveActivityTp(activity) {
  const override = activity.child_tp_overrides?.find(
    (item) => String(item.child_id) === childId.value,
  )

  return Number(override?.tp_override ?? activity.default_tp)
}

const earnedTotal = computed(() =>
  completedActivities.value.reduce((total, activity) => total + effectiveActivityTp(activity), 0),
)
const deductedTotal = computed(() =>
  deductionActivities.value.reduce((total, activity) => total + Number(activity.suggested_deduction || 0), 0),
)
const netTotal = computed(() => earnedTotal.value - deductedTotal.value)

watch(completedIds, () => {
  const incomplete = new Set(incompleteActivities.value.map((activity) => String(activity.id)))
  deductionIds.value = deductionIds.value.filter((id) => incomplete.has(id))
})

function formatCurrency(value) {
  return new Intl.NumberFormat(undefined, { maximumFractionDigits: 2 }).format(Number(value) || 0)
}

function toggleVisibleCompleted() {
  const visibleIds = visibleActivities.value.map((activity) => String(activity.id))

  if (allVisibleCompleted.value) {
    completedIds.value = completedIds.value.filter((id) => !visibleIds.includes(id))
    return
  }

  completedIds.value = [...new Set([...completedIds.value, ...visibleIds])]
}

async function loadData({ background = false } = {}) {
  const hasExistingData = Boolean(child.value)

  if (!background || !hasExistingData) {
    isLoading.value = true
  }

  loadError.value = ''

  try {
    const [user, categoryResult, childResult] = await Promise.all([
      ensureAccount(),
      fetchCategories(),
      fetchChildLedger(childId.value),
    ])

    profile.value = user
    categories.value = categoryResult.categories
    child.value = childResult.child
    summary.value = childResult.summary
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) {
      clearAuthToken()
      await router.replace({ name: 'login' })
      return
    }

    if (background && hasExistingData) {
      console.error('Unable to refresh Trust Points in the background.', error)
    } else {
      loadError.value = error instanceof Error ? error.message : 'Unable to load Trust Points.'
    }
  } finally {
    isLoading.value = false
  }
}

async function submit() {
  if (!completedActivities.value.length && !deductionActivities.value.length) {
    return
  }

  if (deductedTotal.value > remainingCap.value) {
    formError.value = `These deductions exceed today’s remaining limit of ${remainingCap.value} TP.`
    return
  }

  isSaving.value = true
  formError.value = ''

  try {
    const entries = [
      ...completedActivities.value.map((activity) => ({
        type: 'earning',
        commitment_id: activity.id,
        tp_amount: effectiveActivityTp(activity),
      })),
      ...deductionActivities.value.map((activity) => ({
        type: 'deduction',
        commitment_id: activity.id,
        tp_amount: Number(activity.suggested_deduction),
      })),
    ]

    const previousBalance = balance.value
    const earned = earnedTotal.value
    const deducted = deductedTotal.value

    const result = await addLedgerEntries(childId.value, {
      entries,
      remarks: remarks.value || null,
    })

    savedBalance.value = result.current_balance
    savedCount.value = Array.isArray(result.ledger) ? result.ledger.length : entries.length
    savedSummary.value = {
      earnedTotal: earned,
      deductedTotal: deducted,
      netTotal: earned - deducted,
      previousBalanceEtb: previousBalance * conversionRate.value,
    }
    summary.value.current_balance = result.current_balance
    summary.value.deducted_today = Number(summary.value.deducted_today || 0) + deducted
    success.value = true
  } catch (error) {
    if (error instanceof ApiError && error.status === 401) {
      clearAuthToken()
      await router.replace({ name: 'login' })
      return
    }

    formError.value = error instanceof Error ? error.message : 'Unable to save Trust Points.'
  } finally {
    isSaving.value = false
  }
}

function startAnother() {
  success.value = false
  completedIds.value = []
  deductionIds.value = []
  remarks.value = ''
  formError.value = ''
  savedSummary.value = {
    earnedTotal: 0,
    deductedTotal: 0,
    netTotal: 0,
    previousBalanceEtb: 0,
  }
}

usePageActivation(
  () => loadData(),
  () => loadData({ background: true }),
)
</script>

<style scoped>
.trust-points-page {
  display: flex;
  flex-direction: column;
  align-items: center;
  min-height: 100vh;
  min-height: 100dvh;
  background: var(--app-page-background);
  color: var(--color-text);
}

.trust-points-content {
  width: min(100%, 760px);
  margin-inline: auto;
  padding: 20px 24px 44px;
}

.trust-points-breadcrumb {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-bottom: 16px;
  color: var(--color-text-muted);
  font-size: 12px;
}

.trust-points-breadcrumb a {
  color: var(--color-primary);
  text-decoration: none;
}

.trust-points-header h1,
.trust-points-success h1 {
  margin: 0 0 8px;
  font-size: 22px;
}

.trust-points-header p,
.trust-points-empty,
.trust-points-panel-heading p,
.trust-points-success p,
.trust-points-cap {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 13px;
  line-height: 1.5;
}

.trust-points-empty a {
  color: var(--color-primary);
  font-weight: 800;
}

.trust-points-category,
.trust-points-note {
  display: grid;
  gap: 6px;
  margin: 18px 0 14px;
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 700;
}

.trust-points-category select,
.trust-points-note textarea {
  width: 100%;
  min-height: 40px;
  padding: 8px 10px;
  border: 1px solid var(--color-border-strong);
  border-radius: 8px;
  background: var(--color-input);
  color: var(--color-text);
  font: inherit;
}

.trust-points-panel {
  display: grid;
  gap: 12px;
  margin-bottom: 14px;
  padding: 16px;
  border: 1px solid var(--color-border-strong);
  border-radius: 14px;
  background: var(--color-surface);
}

.trust-points-award {
  border-color: var(--color-success-border);
  background: color-mix(in srgb, var(--color-success-soft) 55%, var(--color-surface));
}

.trust-points-deduct {
  border-color: var(--color-danger-border);
  background: color-mix(in srgb, var(--color-danger-soft) 55%, var(--color-surface));
}

.trust-points-panel header {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  align-items: center;
  justify-content: space-between;
}

.trust-points-panel-heading {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  min-width: 0;
}

.trust-points-badge {
  display: grid;
  flex: 0 0 auto;
  place-items: center;
  width: 34px;
  height: 34px;
  border-radius: 50%;
  font-size: 18px;
}

.trust-points-badge-award {
  background: var(--color-success-soft);
  color: var(--color-success);
  border: 1px solid var(--color-success-border);
}

.trust-points-badge-deduct {
  background: var(--color-danger-soft);
  color: var(--color-danger);
  border: 1px solid var(--color-danger-border);
}

.trust-points-panel h2,
.trust-points-summary h2 {
  margin: 0;
  font-size: 14px;
}

.trust-points-award h2 {
  color: var(--color-success);
}

.trust-points-deduct h2 {
  color: var(--color-danger);
}

.trust-points-panel header button {
  min-height: 34px;
  padding: 0 12px;
  border: 1px solid var(--color-success-border);
  border-radius: 999px;
  background: var(--color-success-soft);
  color: var(--color-success);
  font: inherit;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
}

.trust-points-list {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.trust-points-row {
  display: flex;
  gap: 10px;
  align-items: center;
  padding: 10px 12px;
  border: 1px solid var(--color-border-strong);
  border-radius: 12px;
  background: var(--color-surface);
  cursor: pointer;
}

.trust-points-row-award {
  border-color: var(--color-success-border);
}

.trust-points-row-award.is-selected {
  background: var(--color-success-soft);
  box-shadow: inset 3px 0 0 var(--color-success);
}

.trust-points-row-deduct {
  border-color: var(--color-danger-border);
}

.trust-points-row-deduct.is-selected {
  background: var(--color-danger-soft);
  box-shadow: inset 3px 0 0 var(--color-danger);
}

.trust-points-row.is-disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.trust-points-activity-copy {
  display: grid;
  gap: 3px;
  flex: 1 1 auto;
  min-width: 0;
}

.trust-points-activity-copy strong {
  font-size: 13px;
}

.trust-points-activity-copy small {
  color: var(--color-text-muted);
  font-size: 11px;
}

.trust-points-amount {
  flex: 0 0 auto;
  padding: 4px 8px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 800;
  white-space: nowrap;
}

.trust-points-amount-award {
  background: var(--color-success-soft);
  color: var(--color-success);
  border: 1px solid var(--color-success-border);
}

.trust-points-amount-deduct {
  background: var(--color-danger-soft);
  color: var(--color-danger);
  border: 1px solid var(--color-danger-border);
}

.trust-points-amount-muted {
  background: var(--color-chip);
  color: var(--color-text-muted);
  border: 1px solid var(--color-border-strong);
}

.trust-points-summary {
  display: grid;
  gap: 8px;
  margin: 14px 0;
  padding: 14px;
  border-radius: 12px;
  background: var(--color-chip);
}

.trust-points-summary > div {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  color: var(--color-text-muted);
  font-size: 12px;
}

.trust-points-summary strong {
  color: var(--color-text);
}

.trust-points-summary-award strong {
  color: var(--color-success);
}

.trust-points-summary-deduct strong {
  color: var(--color-danger);
}

.trust-points-new-balance {
  padding-top: 8px;
  border-top: 1px solid var(--color-border-strong);
  font-weight: 800;
}

.trust-points-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  margin-top: 12px;
}

.trust-points-primary,
.trust-points-secondary {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 40px;
  padding: 0 16px;
  border: 0;
  border-radius: 999px;
  font: inherit;
  font-size: 13px;
  font-weight: 800;
  text-decoration: none;
  cursor: pointer;
}

.trust-points-primary {
  background: var(--color-primary);
  color: var(--color-on-primary);
}

.trust-points-primary:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.trust-points-secondary {
  border: 1px solid var(--color-border-strong);
  background: var(--color-surface);
  color: var(--color-primary);
}

.trust-points-state,
.trust-points-success {
  margin-top: 40px;
  padding: 28px;
  border: 1px solid var(--color-border-strong);
  border-radius: 16px;
  background: var(--color-surface);
  text-align: center;
}

.trust-points-success {
  display: grid;
  justify-items: center;
  gap: 12px;
}

.trust-points-success-summary {
  width: min(100%, 420px);
  text-align: left;
}

.trust-points-success-icon {
  display: grid;
  place-items: center;
  width: 56px;
  height: 56px;
  border-radius: 50%;
  background: var(--color-chip);
  color: var(--color-primary);
  font-size: 28px;
}

.trust-points-error,
.trust-points-form-error {
  color: var(--color-danger);
}

.trust-points-form-error {
  margin: 0 0 8px;
  font-size: 12px;
}
</style>
