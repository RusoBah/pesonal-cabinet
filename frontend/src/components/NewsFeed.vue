<script setup lang="ts">
import { onMounted, ref } from 'vue'

type NewsArticle = {
    title: string
    url: string
    source: string
    published_at: string
    topic: string
    matches_interest: boolean
    reason: 'profile_interest' | null
}

const articles = ref<NewsArticle[]>([])
const loading = ref(true)
const error = ref('')

async function loadNews() {
    loading.value = true
    error.value = ''

    try {
        const response = await fetch('/api/news/feed', {
            headers: { Accept: 'application/json' },
        })

        if (!response.ok) {
            throw new Error('Не удалось загрузить новости.')
        }

        const result: { data: NewsArticle[] } = await response.json()
        articles.value = result.data
    } catch {
        error.value = 'Не удалось загрузить новости. Попробуй ещё раз.'
    } finally {
        loading.value = false
    }
}

const topicLabels: Record<string, string> = {
  technology: 'Технологии',
  science: 'Наука',
}

onMounted(loadNews)
</script>

<template>
    <section>
        <h2>Новости для вас!</h2>

        <p v-if="loading" role="status">Загружаем новости…</p>

        <div v-else-if="error">
            <p role="alert">{{ error }}</p>
            <button type="button" @click="loadNews">Повторить</button>
        </div>

        <p v-else-if="articles.length === 0">Пока нет новостей по этой теме.</p>

        <ul v-else>
            <li v-for="article in articles" :key="article.url">
                <p v-if="article.reason === 'profile_interest' && topicLabels[article.topic]">
                    В подборке, потому что вы выбрали «{{ topicLabels[article.topic] }}».
                </p>

                <a :href="article.url" target="_blank" rel="noopener noreferrer">
                    {{ article.title }}
                </a>
                <span> — {{ article.source }}</span>
            </li>
        </ul>
    </section>
</template>