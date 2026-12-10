<script setup lang="ts">
import { ref, watch, computed } from 'vue'
import { getCsrfToken } from './lib/csrf'
import ProfileForm from './components/ProfileForm.vue'
import DailyEntertainment from './components/DailyEntertainment.vue'
import NewsFeed from './components/NewsFeed.vue'
import MonthCalendar from './components/MonthCalendar.vue'

const newsFeedRevision = ref(0)

type Habit = {
  id: number
  title: string
  completed: boolean
}

// день, который пользователь смотрит
const localDateFormat = new Intl.DateTimeFormat('sv-SE', { dateStyle: 'short' })
const selectedDate = ref(localDateFormat.format(new Date()))
const dateFormat = new Intl.DateTimeFormat('ru', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' })
const selectedDateLabel = computed(() => dateFormat.format(new Date(selectedDate.value)))
const calendar = ref<InstanceType<typeof MonthCalendar> | null>(null)
const profileDialog = ref<HTMLDialogElement | null>(null)
const habitFormOpen = ref(false)
const habits = ref<Habit[]>([])
const loading = ref(false)
const error = ref('')
const completedCount = computed(
  () => habits.value.filter(habits => habits.completed).length,
)

// Состояния формы

const title = ref('')
// день, с которого начинается новая привычка.
const startsOn = ref(selectedDate.value)
const weekdays = ref<number[]>([])
const saving = ref(false)
const saveError = ref('')
const refreshKey = ref(0)

const days = ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс']

const updatingHabit = ref(false)
const completionError = ref('')

const zodiacSign = ref<string | null | undefined>(undefined)

function selectToday() {
  selectedDate.value = localDateFormat.format(new Date())
  calendar.value?.showSelectedMonth()
}

function toggleHabitForm() {
  if (!habitFormOpen.value) startsOn.value = selectedDate.value
  habitFormOpen.value = !habitFormOpen.value
}

async function toggleHabit(habit:Habit) {
  const date = selectedDate.value

  if (!date || updatingHabit.value) return

  if (habit.completed && !window.confirm(`Снять отметку за ${date}?`)) {
    return
  }

  updatingHabit.value = true
  completionError.value = ''

  try {
    const url = `/api/habits/${habit.id}/completion`

    const response = await fetch(
      habit.completed ? `${url}?${new URLSearchParams({ date })}` : url,
      {
        method: habit.completed ? 'DELETE' : 'PUT',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-XSRF-TOKEN': getCsrfToken(),
        },
        body: habit.completed ? undefined : JSON.stringify({ date }),
      },
    )

    if (!response.ok) {
      throw new Error(`Не удалось изменить отметку (${response.status}).`)
    }

    refreshKey.value++
  } catch (error) {
    completionError.value = error instanceof Error ? error.message : 'Ошибка сохранения.'
  } finally {
    updatingHabit.value = false
  }
  
}

// связывает поле даты во Vue с GET /api/habits
// Список загружается при смене даты и после успешного сохранения
watch([selectedDate, refreshKey], async ([date], _, onCleanup) => {

  /* 
  Допустим, запрос за 7-е ещё выполняется, а уже выбрали 9-е. 
  Без отмены старый ответ может прийти позже нового, 
  и под датой 9 декабря окажется список за 7 декабря.
  */
  const request = new AbortController()
  onCleanup(() => request.abort())

  habits.value = []
  error.value = ''
  loading.value = Boolean(date)

  if (!date) return

  try {
    const query = new URLSearchParams({ date })
    const response = await fetch(`/api/habits?${query}`, {
      headers: { Accept: 'application/json' },
      signal: request.signal,
    })

    if (!response.ok) throw new Error(`HTTP ${response.status}`)

    const result: { data: Habit[] } = await response.json()
    habits.value = result.data
  } catch {
    if (!request.signal.aborted) {
      error.value = 'Не удалось загрузить привычки.'
    }
  } finally {
    if (!request.signal.aborted) loading.value = false
  }
}, { immediate: true })



async function createHabit() {
  if (saving.value) return

  saveError.value = ''
  saving.value = true

  try{
    
    const response = await fetch('/api/habits', {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-XSRF-TOKEN': getCsrfToken(),
      },
      body: JSON.stringify({
        title: title.value,
        starts_on: startsOn.value,
        weekdays: weekdays.value,
      }),
    })

    if (response.status === 422) {
      const result = await response.json()
      const errors = result.errors as Record<string, string[]> | undefined
      saveError.value = Object.values(errors ?? {}).flat().join(' ')
        || 'Проверь поля формы.'
      return
    }

    if (!response.ok) throw new Error(`Не удалось сохранить привычку (${response.status}).`)

    title.value = ''
    weekdays.value = []
    habitFormOpen.value = false
    refreshKey.value++
  } catch (error) {
    saveError.value = error instanceof Error ? error.message : 'Не удалось сохранить привычку.'
  }finally {
    saving.value = false
  }
}

</script>

<template>
  <main class="dashboard">
    <header class="section-heading dashboard-header">
      <h1>Мой день</h1>
      <button type="button" @click="profileDialog?.showModal()">Профиль</button>
    </header>

    <section class="section-heading selected-day">
      <div>
        <h2>{{ selectedDateLabel }}</h2>
        <p>Выбранный день</p>
      </div>
      <button type="button" @click="selectToday">Сегодня</button>
    </section>

    <div class="dashboard-columns">
      <div class="dashboard-column">
        <MonthCalendar ref="calendar" v-model="selectedDate" />

        <section class="panel">
          <div class="section-heading">
            <h2>Привычки</h2>
            <button type="button" :aria-expanded="habitFormOpen" @click="toggleHabitForm">
              {{ habitFormOpen ? 'Отмена' : '+ Добавить' }}
            </button>
          </div>

          <p v-if="loading" role="status">Загрузка привычек…</p>
          <p v-else-if="error" role="alert">{{ error }}</p>
          <p v-else-if="habits.length === 0">На этот день привычек нет.</p>
          <template v-else>
            <p class="muted">Выполнено {{ completedCount }} из {{ habits.length }}</p>
            <ul class="habit-list">
              <li v-for="habit in habits" :key="habit.id">
                <label>
                  <input type="checkbox" :checked="habit.completed" :disabled="updatingHabit"
                    @click.prevent="toggleHabit(habit)">
                  {{ habit.title }}
                </label>
              </li>
            </ul>
          </template>
          <p v-if="completionError" role="alert">{{ completionError }}</p>

          <form v-if="habitFormOpen" class="editor-form" @submit.prevent="createHabit">
            <label>
              Название привычки
              <input v-model.trim="title" required maxlength="255">
            </label>
            <label>
              Дата начала
              <input v-model="startsOn" type="date" required>
            </label>
            <fieldset>
              <legend>Дни недели</legend>
              <label v-for="(day, index) in days" :key="day">
                <input v-model="weekdays" type="checkbox" :value="index + 1">
                {{ day }}
              </label>
            </fieldset>
            <button type="submit" :disabled="saving || !title || weekdays.length === 0">
              {{ saving ? 'Сохраняем…' : 'Добавить привычку' }}
            </button>
            <p v-if="saveError" role="alert">{{ saveError }}</p>
          </form>
        </section>
      </div>

      <div class="dashboard-column">
        <NewsFeed :key="newsFeedRevision" @open-interests="profileDialog?.showModal()" />
        <DailyEntertainment :date="selectedDate" :zodiac-sign="zodiacSign" />
      </div>
    </div>

    <dialog ref="profileDialog" aria-label="Профиль">
      <form method="dialog" class="dialog-close">
        <button type="submit" aria-label="Закрыть профиль">×</button>
      </form>
      <ProfileForm @saved="newsFeedRevision++" @zodiac-change="zodiacSign = $event" />
    </dialog>
  </main>
</template>
