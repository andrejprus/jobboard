import {
    BellIcon,
    BookmarkIcon,
    CalendarDaysIcon,
    ChartBarIcon,
    ChatBubbleLeftRightIcon,
    Cog6ToothIcon,
    DocumentTextIcon,
    HeartIcon,
    HomeIcon,
    MagnifyingGlassIcon,
    PaperAirplaneIcon,
    ShieldCheckIcon,
    SparklesIcon,
    UserCircleIcon,
} from '@heroicons/vue/24/outline';

// CandidateLayout uses one navigation definition for its desktop and mobile links.
export const navSections = [
    {
        id: 'main',
        label: null,
        items: [
            { id: 'dashboard', label: 'Dashboard', to: '/candidate', exact: true, status: 'ready', icon: HomeIcon },
            { id: 'jobs', label: 'Find jobs', to: '/candidate/jobs', status: 'ready', icon: MagnifyingGlassIcon },
            { id: 'recommendations', label: 'Recommendations', to: '/candidate/recommendations', status: 'ready', icon: SparklesIcon },
            { id: 'profile', label: 'My profile', to: '/candidate/profile', status: 'ready', icon: UserCircleIcon },
            { id: 'resumes', label: 'My resumes', to: '/candidate/resumes', status: 'ready', icon: DocumentTextIcon },
            { id: 'applications', label: 'My applications', to: '/candidate/applications', status: 'ready', icon: PaperAirplaneIcon },
            { id: 'favorites', label: 'Favorites', to: '/candidate/favorites', status: 'ready', icon: HeartIcon },
            { id: 'saved-searches', label: 'Saved searches', to: '/candidate/saved-searches', status: 'ready', icon: BookmarkIcon },
            { id: 'interviews', label: 'Interviews', to: '/candidate/interviews', status: 'ready', icon: CalendarDaysIcon },
            { id: 'messages', label: 'Messages', to: '/candidate/messages', status: 'ready', icon: ChatBubbleLeftRightIcon },
            { id: 'notifications', label: 'Notifications', to: '/candidate/notifications', status: 'ready', icon: BellIcon },
            { id: 'statistics', label: 'Statistics', to: '/candidate/statistics', status: 'ready', icon: ChartBarIcon },
            { id: 'privacy', label: 'Privacy', to: '/candidate/privacy', status: 'ready', icon: ShieldCheckIcon },
            { id: 'settings', label: 'Settings', to: '/candidate/settings', status: 'ready', icon: Cog6ToothIcon },
        ],
    },
];
