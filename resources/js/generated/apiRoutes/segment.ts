// Сгенерировано командой php tools/api/client-routes.php из именованных маршрутов Laravel.
export type RouteKey = number | string;

export function segment(value: RouteKey): string {
    return encodeURIComponent(value);
}
