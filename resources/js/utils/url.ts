// До нормализации URL исключаем управляющие символы C0, пробел и обратную косую черту.
export function hasUnsafeUrlCharacters(value: string): boolean {
    for (let index = 0; index < value.length; index++) {
        if (value.charCodeAt(index) <= 0x20 || value[index] === '\\') return true;
    }
    return false;
}
