<script setup lang="ts">
import { ref, watch, computed } from 'vue'
import { getCsrfToken } from './lib/csrf'
import ProfileForm from './components/ProfileForm.vue'
import DailyEntertainment from './components/DailyEntertainment.vue'
import NewsFeed from './components/NewsFeed.vue'

const newsFeedRevision = ref(0)

type Habit = {
  id: number
  title: string
  completed: boolean
}

// день, который пользователь смотрит
const selectedDate = ref('2026-12-07')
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
    refreshKey.value++
  } catch (error) {
    saveError.value = error instanceof Error ? error.message : 'Не удалось сохранить привычку.'
  }finally {
    saving.value = false
  }
}

</script>

<template>
  <main>
    <h1>Мой день</h1>

    <label>
      Выбранная дата
      <input v-model="selectedDate" type="date">
    </label>

    <p v-if="!selectedDate">Выбери дату.</p>
    <p v-else-if="loading">Загрузка привычек…</p>
    <p v-else-if="error" role="alert">{{ error }}</p>
    <p v-else-if="habits.length === 0">На этот день привычек нет.</p>

    <ul v-else>
      <li v-for="habit in habits" :key="habit.id">
        <label>
          <input type="checkbox" :checked="habit.completed" :disabled="updatingHabit"
            @click.prevent="toggleHabit(habit)">
          {{ habit.title }}
        </label>
        {{ habit.title }} — {{ habit.completed ? 'Выполнено' : 'Не выполнено' }}
      </li>
      <p v-if="completionError" role="alert">{{ completionError }}</p>
      <p v-if="!loading && !error && habits.length > 0">
        Выполнено {{ completedCount }} из {{ habits.length }}
      </p>
    </ul>

    <form @submit.prevent="createHabit">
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

    <DailyEntertainment :date="selectedDate" :zodiac-sign="zodiacSign"/>
  </main>

<ProfileForm @saved="newsFeedRevision++" @zodiac-change="zodiacSign = $event" />

<NewsFeed :key="newsFeedRevision" />
</template>
