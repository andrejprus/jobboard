// Source-scanning helpers shared by the structure tests (isolation, routes).

// Every module specifier a source mentions: static and dynamic imports, require, scss @use/@import.
const SPECIFIER_PATTERNS = [
    /\bfrom\s*['"]([^'"]+)['"]/g,
    /\bimport\s*['"]([^'"]+)['"]/g,
    /\bimport\(\s*['"]([^'"]+)['"]\s*\)/g,
    /\brequire\(\s*['"]([^'"]+)['"]\s*\)/g,
    /@(?:use|import|forward)\s+['"]([^'"]+)['"]/g,
];

// Comments (// ..., /* ... */) talk about imports without making any; strings like 'http://x' stay (no space before //).
export function withoutComments(text) {
    return text.replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|\s)\/\/.*$/gm, '$1');
}

export function specifiersOf(text) {
    const code = withoutComments(text);
    return SPECIFIER_PATTERNS.flatMap((re) => [...code.matchAll(re)].map((m) => m[1]));
}

// import(`./${x}`) or import(variable): cannot be checked
export const UNRESOLVABLE_IMPORT = /\bimport\(\s*(?!['"]\s*[^'"]+['"]\s*\))/;

// a static `import x from ...` / `import '...'` statement (not a call to import())
export const STATIC_IMPORT = /^\s*import\s*[^(\s]/m;
