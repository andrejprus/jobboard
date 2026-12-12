// Сгенерировано командой php tools/api/client-routes.php из именованных маршрутов Laravel.
import { segment, type RouteKey } from './segment';

export const taxonomyCategoriesChildren = (category: RouteKey) => `/v1/job-categories/${segment(category)}/children` as const;
export const taxonomyCategoriesIndex = () => '/v1/job-categories' as const;
export const taxonomyCategoriesProfessions = (category: RouteKey) => `/v1/job-categories/${segment(category)}/professions` as const;
export const taxonomyCategoriesShow = (category: RouteKey) => `/v1/job-categories/${segment(category)}` as const;
export const taxonomyIndustriesIndex = () => '/v1/industries' as const;
export const taxonomyProfessionsCategories = (profession: RouteKey) => `/v1/professions/${segment(profession)}/categories` as const;
export const taxonomyProfessionsCertifications = (profession: RouteKey) => `/v1/professions/${segment(profession)}/certifications` as const;
export const taxonomyProfessionsIndex = () => '/v1/professions' as const;
export const taxonomyProfessionsRelated = (profession: RouteKey) => `/v1/professions/${segment(profession)}/related` as const;
export const taxonomyProfessionsSearch = () => '/v1/professions/search' as const;
export const taxonomyProfessionsShow = (profession: RouteKey) => `/v1/professions/${segment(profession)}` as const;
export const taxonomyProfessionsSkills = (profession: RouteKey) => `/v1/professions/${segment(profession)}/skills` as const;
export const taxonomyProfessionsSpecializations = (profession: RouteKey) => `/v1/professions/${segment(profession)}/specializations` as const;
export const taxonomySkillsSearch = () => '/v1/skills/search' as const;
