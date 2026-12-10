<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{ 
  date: string 
  zodiacSign?: string | null 
}>()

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
  <section v-if="affirmation">
    <h2>Развлечения</h2>
    <h3>Установка дня</h3>
    <p>{{ affirmation }}</p>
  </section>
 
  <h3>Гороскоп</h3>

  <template v-if="horoscope">
    <p>{{ horoscope }}</p>
    <small>Развлекательный текст</small>
  </template>

  <p v-else-if="zodiacSign === null">
    Укажи дату рождения в профиле, чтобы увидеть гороскоп.
  </p>
</template>
