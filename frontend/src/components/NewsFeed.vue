<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { getCsrfToken } from '../lib/csrf'

type Reaction = 'like' | 'dislike'

type NewsArticle = {
    title: string
    url: string
    source: string
    published_at: string
    topic: string
    matches_interest: boolean
    reason: 'profile_interest' | null
    id: string
    reaction: Reaction | null
    score_breakdown: {
        interest: number
        reactions: number
    }
}

const articles = ref<NewsArticle[]>([])
const mode = ref('')
const loading = ref(true)
const error = ref('')

const updatingReactions = ref(false)
const reactionError = ref('')

async function changeReaction(article?: NewsArticle, reaction?: Reaction) {
    if (updatingReactions.value) return

    if (!article && !window.confirm('Сбросить все реакции на новости?')) {
        return
    }

    updatingReactions.value = true
    reactionError.value = ''

    try {
        const url = article
            ? `/api/news/reactions/${article.id}`
            : '/api/news/reactions'

        const response = await fetch(url, {
            method: article ? 'PUT' : 'DELETE',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': getCsrfToken(),
            },
            body: article ? JSON.stringify({ reaction }) : undefined,
        })

        if (response.status === 404 && article) {
            reactionError.value = 'Новость больше недоступна для оценки. Лента обновлена.'
            await loadNews()
            return
        }

        if (!response.ok) throw new Error()

        await loadNews()
    } catch {
        reactionError.value = 'Не удалось изменить реакции. Попробуй ещё раз.'
    } finally {
        updatingReactions.value = false
    }
}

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

        const result: { data: NewsArticle[]; mode: string } = await response.json()
        articles.value = result.data
        mode.value = result.mode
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
        <p v-if="mode === 'demo'">Демонстрационная лента. Примеры для проверки персонализации</p>

        <p v-if="loading" role="status">Загружаем новости…</p>

        <div v-else-if="error">
            <p role="alert">{{ error }}</p>
            <button type="button" @click="loadNews">Повторить</button>
        </div>

        <p v-else-if="articles.length === 0">Пока нет новостей по этой теме.</p>

        <ul v-else>
            <li v-for="article in articles" :key="article.url">
                <p v-if="article.score_breakdown.reactions > 0">
                    Поднято в ленте благодаря вашим оценкам этой темы.
                </p>
                <p v-else-if="article.score_breakdown.reactions < 0">
                    Опущено в ленте из-за ваших оценок этой темы.
                </p>

                <button type="button" :aria-pressed="article.reaction === 'like'" :disabled="updatingReactions"
                    @click="changeReaction(article, 'like')">
                    Интересно
                </button>

                <button type="button" :aria-pressed="article.reaction === 'dislike'" :disabled="updatingReactions"
                    @click="changeReaction(article, 'dislike')">
                    Не интересно
                </button>

                <p v-if="article.reason === 'profile_interest' && topicLabels[article.topic]">
                    В подборке, потому что вы выбрали «{{ topicLabels[article.topic] }}».
                </p>

                <span v-if="mode === 'demo'">{{ article.title }}</span>
                <a v-else :href="article.url" target="_blank" rel="noopener noreferrer">
                    {{ article.title }}
                </a>
                <span> — {{ article.source }}</span>
            </li>
            <button type="button" :disabled="loading || updatingReactions" @click="changeReaction()">
                Сбросить реакции
            </button>

            <p v-if="reactionError" role="alert">{{ reactionError }}</p>
        </ul>
    </section>
</template>
