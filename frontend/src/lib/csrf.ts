export function getCsrfToken(): string {
   const cookie = document.cookie
    .split('; ')
    .find(cookie => cookie.startsWith('XSRF-TOKEN='))

  if (!cookie) {
    throw new Error('Обнови страницу и попробуй снова.')
  }

  return decodeURIComponent(cookie.slice('XSRF-TOKEN='.length))
}