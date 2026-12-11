// Сгенерировано командой php tools/api/client-routes.php из именованных маршрутов Laravel.
import { segment, type RouteKey } from './segment';

export const geographyCity = (city: RouteKey) => `/v1/cities/${segment(city)}` as const;
export const geographyCountries = () => '/v1/countries' as const;
export const geographyCountry = (country: RouteKey) => `/v1/countries/${segment(country)}` as const;
export const geographyCountryCities = (country: RouteKey) => `/v1/countries/${segment(country)}/cities` as const;
export const geographyRegion = (region: RouteKey) => `/v1/regions/${segment(region)}` as const;
export const geographyRegionCities = (region: RouteKey) => `/v1/regions/${segment(region)}/cities` as const;
export const geographyRegions = (country: RouteKey) => `/v1/countries/${segment(country)}/regions` as const;
export const geographySearch = () => '/v1/locations/search' as const;
