<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{ date: string }>()

const affirmations = [
  'Сегодня достаточно сделать один небольшой шаг.',
  'Я могу начать с того, что уже умею.',
  'Я могу двигаться в своём темпе.',
  'Я замечаю то, что у меня получается.',
  'Сегодня я выделю время на то, что для меня важно.',
]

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
</template>
