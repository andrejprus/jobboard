const retry = document.querySelector('[data-pwa-retry]');
if (retry instanceof HTMLButtonElement) {
    retry.hidden = false;
    retry.addEventListener('click', () => location.reload());
}

const timestamp = document.querySelector('[data-pwa-snapshot-time]');
if (timestamp instanceof HTMLTimeElement) {
    timestamp.textContent = new Intl.DateTimeFormat(document.documentElement.lang, {
        dateStyle: 'medium', timeStyle: 'short',
    }).format(new Date(timestamp.dateTime));
}
