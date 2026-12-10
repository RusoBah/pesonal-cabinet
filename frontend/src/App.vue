<script setup lang="ts">
import { ref, watch} from 'vue'

type Habit = {
  id:number
  title: string
  completed: boolean
}

const selectedDate = ref('2026-12-07')
const habits = ref<Habit[]>([])
const loading = ref(false)
const error = ref('')

watch(selectedDate, async (date, _, onCleanup) => {
  const request = new AbortController()
  onCleanup(() => request.abort())

  habits.value = []
  error.value = ''
  loading.value = Boolean(date)

  if (!date) return

  try {
    const query = new URLSearchParams({date})
    const response = await fetch(`/api/habits?${query}`,{
      headers: { Accept: 'application/json' },
      signal: request.signal,
    })

    if (!response.ok) throw new Error(`HTTP ${response.status}`)

    const result: {data: Habit[]} = await response.json()
    habits.value = result.data
  } catch {
    if (!request.signal.aborted) {
      error.value = 'Не удалось загрузить привычки.'
    }
  }finally {
    if (!request.signal.aborted) loading.value = false
  }
}, { immediate: true })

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
        {{ habit.title }} — {{ habit.completed ? 'Выполнено' : 'Не выполнено' }}
      </li>
    </ul>
  </main>
</template>


