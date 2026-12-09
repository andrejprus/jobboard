import { createRouter, createWebHistory } from 'vue-router'
import HomeView from '../views/HomeView.vue'
import { useAuthStore } from '@/stores/auth'
import { safeRedirect } from './redirect'

// meta.requiresAuth: any logged-in user; meta.role: only users with that role (implies auth);
// meta.guestOnly: pages that make no sense once logged in (login, register).
export const routes = [
    {
        path: '/',
        name: 'home',
        component: HomeView
    },
    {
        path: '/login',
        name: 'login',
        component: () => import('../views/Auth/LoginView.vue'),
        meta: { guestOnly: true }
    },
    {
        path: '/register',
        name: 'register',
        component: () => import('../views/Auth/RegisterView.vue'),
        meta: { guestOnly: true }
    },
    {
        path: '/jobs',
        name: 'jobs',
        component: () => import('../views/Jobs/JobIndex.vue')
    },
    {
        path: '/jobs/create',
        name: 'job-create',
        component: () => import('../views/Jobs/JobCreate.vue'),
        meta: { requiresAuth: true, role: 'employer' }
    },
    {
        path: '/jobs/:slug',
        name: 'job-details',
        component: () => import('../views/Jobs/JobShow.vue')
    },
    {
        path: '/about',
        name: 'about',
        component: () => import('../views/AboutView.vue')
    },
    {
        path: '/employer/dashboard',
        name: 'employer-dashboard',
        component: () => import('../views/Employer/EmployerDashboard.vue'),
        meta: { requiresAuth: true, role: 'employer' }
    },
    {
        path: '/employer/search',
        name: 'candidate-search',
        component: () => import('../views/Employer/CandidateSearch.vue'),
        meta: { requiresAuth: true, role: 'employer' }
    },
    {
        path: '/employer/alerts',
        name: 'resume-alerts',
        component: () => import('../views/Employer/ResumeAlerts.vue'),
        meta: { requiresAuth: true, role: 'employer' }
    },
    {
        path: '/jobs/:id/match',
        name: 'candidate-match',
        component: () => import('../views/Employer/CandidateMatch.vue'),
        meta: { requiresAuth: true, role: 'employer' }
    },
    {
        path: '/profile',
        name: 'profile',
        component: () => import('../views/Seeker/Profile.vue'),
        meta: { requiresAuth: true }
    },
    {
        path: '/contact',
        name: 'contact',
        component: () => import('../views/ContactView.vue')
    },
    {
        path: '/chat',
        name: 'chat',
        component: () => import('../views/ChatView.vue'),
        meta: { requiresAuth: true }
    },
    {
        path: '/:pathMatch(.*)*',
        name: 'not-found',
        component: () => import('../views/NotFoundView.vue')
    }
]

// Vue Router 5 style guard: return a location to redirect, `true` to continue (no `next()`).
export async function authGuard(to) {
    const authStore = useAuthStore();
    // Ask the server who is logged in once per page load, so protected pages and the
    // navigation bar both know the user before anything renders.
    await authStore.ensureUser();

    if ((to.meta.requiresAuth || to.meta.role) && !authStore.isAuthenticated) {
        return { name: 'login', query: { redirect: to.fullPath } };
    }
    if (to.meta.role && authStore.user.role !== to.meta.role) {
        return { name: 'jobs' };
    }
    if (to.meta.guestOnly && authStore.isAuthenticated) {
        return safeRedirect(to.query.redirect);
    }
    return true;
}

export function scrollBehavior(to, from, savedPosition) {
    return savedPosition || { top: 0 };
}

const router = createRouter({
    history: createWebHistory(),
    routes,
    scrollBehavior,
})

router.beforeEach(authGuard);

export default router
