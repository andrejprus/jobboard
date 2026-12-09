// Default texts of the shared primitives (components/ui, charts, tables, feedback, navigation).
// Every one of them can be overridden with a prop, so an audience module passes its own wording
// from its copy.js. These defaults are plain English until a later program extracts strings.
export const defaults = {
    loading: 'Loading',
    retry: 'Try again',
    dismiss: 'Dismiss notification',
    notificationsRegion: 'Notifications',
    noData: 'No data to show yet',
    emptyTitle: 'Nothing here yet',
    errorTitle: 'Something went wrong',
    skipToContent: 'Skip to main content',
    table: {
        previous: 'Previous',
        next: 'Next',
        pagination: 'Pagination',
        page: (page, lastPage) => `Page ${page} of ${lastPage}`,
        total: (total) => `${total} in total`,
        sortedAscending: 'sorted ascending',
        sortedDescending: 'sorted descending',
    },
    chart: {
        tableCaption: (title) => `${title}: data table`,
        labelHeader: 'Label',
        valueHeader: 'Value',
    },
    trend: { up: 'up', down: 'down', flat: 'unchanged' },
};
