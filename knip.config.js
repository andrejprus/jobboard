export default {
    // Laravel вызывает пакет из команды artisan dev через диспетчер npm.
    // Vite загружает флаги через import.meta.glob. Этот импорт проверяет check:architecture.
    ignoreDependencies: ['concurrently', 'flag-icons'],
};
