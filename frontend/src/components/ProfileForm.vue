<script setup lang="ts">
import { getCsrfToken } from '../lib/csrf'
import { onMounted, ref } from 'vue'

type Profile = {
    birth_date: string | null
    interests: string[]
    age: number | null
    zodiac_sign: string | null
}

const interestOptions = [
    { value: 'technology', label: 'Технологии' },
    { value: 'science', label: 'Наука' },
    { value: 'culture', label: 'Культура' },
    { value: 'sports', label: 'Спорт' },
    { value: 'business', label: 'Бизнес' },
]

const zodiacLabels: Record<string, string> = {
    aries: 'Овен',
    taurus: 'Телец',
    gemini: 'Близнецы',
    cancer: 'Рак',
    leo: 'Лев',
    virgo: 'Дева',
    libra: 'Весы',
    scorpio: 'Скорпион',
    sagittarius: 'Стрелец',
    capricorn: 'Козерог',
    aquarius: 'Водолей',
    pisces: 'Рыбы',
}

const profile = ref<Profile | null>(null)
const birthDate = ref('')
const interests = ref<string[]>([])
const saving = ref(false)
const error = ref('')
const saved = ref(false)

const emit = defineEmits<{ 
    saved: []
    'zodiac-change': [sign: string | null] 
}>()

function applyProfile(data: Profile) {
    profile.value = data
    birthDate.value = data.birth_date ?? ''
    interests.value = [...data.interests]
    emit('zodiac-change', data.zodiac_sign)
}

onMounted(async () => {
    try {
        const response = await fetch('/api/profile', {
            headers: { Accept: 'application/json' },
        })

        if (!response.ok) throw new Error()

        const result: { data: Profile } = await response.json()
        applyProfile(result.data)
    } catch {
        error.value = 'Не удалось загрузить профиль. Обнови страницу.'
    }
})

async function saveProfile() {
    if (!profile.value || saving.value) return

    saving.value = true
    saved.value = false
    error.value = ''

    try {
        const response = await fetch('/api/profile', {
            method: 'PUT',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': getCsrfToken(),
            },
            body: JSON.stringify({
                birth_date: birthDate.value || null,
                interests: interests.value,
            }),
        })

        if (response.status === 422) {
            const result = await response.json()
            const errors = result.errors as Record<string, string[]> | undefined
            error.value = Object.values(errors ?? {}).flat().join(' ')
                || 'Проверь поля профиля.'
            return
        }

        if (!response.ok) throw new Error('Не удалось сохранить профиль.')

        const result: { data: Profile } = await response.json()
        applyProfile(result.data)
        saved.value = true
        emit('saved')
    } catch (cause) {
        error.value = cause instanceof Error ? cause.message : 'Не удалось сохранить профиль.'
    } finally {
        saving.value = false
    }
}

</script>

<template>
    <section>
        <h2>Профиль</h2>

        <p v-if="error" role="alert">{{ error }}</p>
        <p v-if="!profile && !error">Загрузка профиля…</p>

        <form v-if="profile" class="editor-form" @submit.prevent="saveProfile" @input="saved = false">
            <fieldset :disabled="saving">
                <label>
                    Дата рождения
                    <input v-model="birthDate" type="date">
                </label>

                <fieldset>
                    <legend>Интересы</legend>

                    <label v-for="option in interestOptions" :key="option.value">
                        <input v-model="interests" type="checkbox" :value="option.value">
                        {{ option.label }}
                    </label>
                </fieldset>

                <button type="submit">{{ saving ? 'Сохраняем…' : 'Сохранить профиль' }}</button>
            </fieldset>

            <p v-if="saved" role="status">Профиль сохранён.</p>
        </form>

        <dl v-if="profile && profile.age !== null">
            <dt>Возраст</dt>
            <dd>{{ profile.age }}</dd>
            <dt>Знак зодиака</dt>
            <dd>{{ zodiacLabels[profile.zodiac_sign ?? ''] ?? '—' }}</dd>
        </dl>
    </section>
</template>
