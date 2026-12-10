<script setup lang="ts">
import { computed, ref, watch } from 'vue'

const props = defineProps<{
  date: string
  zodiacSign?: string | null
}>()

const cards = [
  'Шут',
  'Маг',
  'Императрица',
  'Колесо Фортуны',
  'Звезда',
  'Солнце',
] as const

type TarotCard = (typeof cards)[number]

const tarotCard = ref<TarotCard | null>(null)
const diceResult = ref<number | null>(null)

watch(() => props.date, (date) => {
  tarotCard.value = null
  diceResult.value = null

  if (!date) return

  const savedCard = localStorage.getItem(`my-day:tarot:${date}`)
  const savedRoll = Number(localStorage.getItem(`my-day:dice:${date}`))

  tarotCard.value = cards.find(card => card === savedCard) ?? null

  if (Number.isInteger(savedRoll) && savedRoll >= 1 && savedRoll <= 6) {
    diceResult.value = savedRoll
  }
}, { immediate: true })

function drawCard() {
  if (!props.date || tarotCard.value !== null) return

  const card = cards[Math.floor(Math.random() * cards.length)]!
  localStorage.setItem(`my-day:tarot:${props.date}`, card)
  tarotCard.value = card
}

function rollDice() {
  if (!props.date) return

  const roll = Math.floor(Math.random() * 6) + 1
  localStorage.setItem(`my-day:dice:${props.date}`, String(roll))
  diceResult.value = roll
}

const focusBySign: Record<string, string> = {
  aries: 'довести до конца одно начатое дело',
  taurus: 'уделить время бытовому вопросу',
  gemini: 'записать свежую идею',
  cancer: 'найти время для близких',
  leo: 'поделиться результатом своей работы',
  virgo: 'навести порядок в списке задач',
  libra: 'выделить время на отдых',
  scorpio: 'сосредоточиться на одном важном вопросе',
  sagittarius: 'попробовать новый подход к знакомой задаче',
  capricorn: 'разбить большую задачу на маленькие шаги',
  aquarius: 'обсудить с кем-нибудь новую идею',
  pisces: 'оставить время для творчества',
}

const dailyPhrases = [
  'Начните с того, что можно сделать за несколько минут.',
  'Выберите удобный темп и оставьте время на паузу.',
  'Вечером отметьте, что получилось.',
]

const affirmations = [
  'Сегодня достаточно сделать один небольшой шаг.',
  'Я могу начать с того, что уже умею.',
  'Я могу двигаться в своём темпе.',
  'Я замечаю то, что у меня получается.',
  'Сегодня я выделю время на то, что для меня важно.',
]

const horoscope = computed(() => {
  if (!props.date || !props.zodiacSign) return ''

  const focus = focusBySign[props.zodiacSign]
  if (!focus) return ''

  const day = Date.parse(`${props.date}T00:00:00Z`) / 86_400_000
  const index = ((day % dailyPhrases.length) + dailyPhrases.length) % dailyPhrases.length

  return `Сегодня можно ${focus}. ${dailyPhrases[index]}`
})

const affirmation = computed(() => {
  if (!props.date) return ''

  const day = Date.parse(`${props.date}T00:00:00Z`) / 86_400_000
  const index = ((day % affirmations.length) + affirmations.length)
    % affirmations.length

  return affirmations[index]
})
</script>

<template>
  <section v-if="date" class="panel entertainment ga-maamli-regular">
    <h2>Развлечения</h2>
    <div class="entertainment-grid">
      <details class="entertainment-tile">
        <summary><strong>Гороскоп</strong><span>Открыть</span></summary>
        <template v-if="horoscope">
          <p>{{ horoscope }}</p>
          <small>Развлекательный текст</small>
        </template>
        <p v-else-if="zodiacSign === null">Укажи дату рождения в профиле, чтобы увидеть гороскоп.</p>
        <p v-else>Загружаем профиль…</p>
      </details>

      <div class="entertainment-tile">
        <h3>Карта Таро</h3>
        <button type="button" :disabled="tarotCard !== null" @click="drawCard">Вытянуть</button>
        <p v-if="tarotCard" role="status">Ваша карта — {{ tarotCard }}.</p>
      </div>

      <div class="entertainment-tile">
        <h3>Кубик</h3>
        <button type="button" @click="rollDice">Бросить</button>
        <p v-if="diceResult !== null" role="status">Выпало: {{ diceResult }}.</p>
      </div>
    </div>

    <div v-if="affirmation" class="affirmation">
      <h3>Установка дня</h3>
      <p>{{ affirmation }}</p>
    </div>
  </section>
</template>
