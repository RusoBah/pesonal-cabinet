<script setup lang="ts">
import { computed, ref, watch } from 'vue'

const date = defineModel<string>({ required: true })
const month = ref(date.value.slice(0, 7))
const weekdays = ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс']
const monthFormat = new Intl.DateTimeFormat('ru', { month: 'long', year: 'numeric', timeZone: 'UTC' })
const dayFormat = new Intl.DateTimeFormat('ru', { dateStyle: 'full', timeZone: 'UTC' })
const firstDay = computed(() => new Date(`${month.value}-01T00:00:00Z`))
const monthLabel = computed(() => monthFormat.format(firstDay.value).replace(/ г\.$/, ''))
const leadingDays = computed(() => (firstDay.value.getUTCDay() + 6) % 7)
const monthDays = computed(() => {
  const end = new Date(firstDay.value)
  end.setUTCMonth(end.getUTCMonth() + 1, 0)
  return end.getUTCDate()
})

watch(date, value => { month.value = value.slice(0, 7) })

function moveMonth(offset: number) {
  const next = new Date(firstDay.value)
  next.setUTCMonth(next.getUTCMonth() + offset)
  month.value = next.toISOString().slice(0, 7)
}

function dayValue(day: number) {
  return `${month.value}-${String(day).padStart(2, '0')}`
}

function showSelectedMonth() {
  month.value = date.value.slice(0, 7)
}

defineExpose({ showSelectedMonth })
</script>

<template>
  <section class="panel calendar" aria-label="Календарь">
    <h2>Календарь</h2>
    <div class="section-heading calendar-navigation">
      <strong aria-live="polite">{{ monthLabel }}</strong>
      <div class="actions">
        <button type="button" aria-label="Предыдущий месяц" @click="moveMonth(-1)">‹</button>
        <button type="button" aria-label="Следующий месяц" @click="moveMonth(1)">›</button>
      </div>
    </div>
    <div class="calendar-grid">
      <span v-for="weekday in weekdays" :key="weekday" class="weekday">{{ weekday }}</span>
      <span v-for="blank in leadingDays" :key="'blank-' + blank" aria-hidden="true"></span>
      <button v-for="day in monthDays" :key="day" type="button" class="calendar-day"
        :aria-label="dayFormat.format(new Date(dayValue(day)))"
        :aria-pressed="date === dayValue(day)" @click="date = dayValue(day)">
        {{ day }}
      </button>
    </div>
  </section>
</template>
