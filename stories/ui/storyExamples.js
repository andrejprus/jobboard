export const narrowViewport = { viewport: { value: 'mobile2', isRotated: false } };
export const mobileViewport = { viewport: { value: 'mobile1', isRotated: false } };
export const longJobTitle = 'Leitung der bereichsübergreifenden Softwareentwicklung und Personalplanung';
export const longInterviewLabel = 'Dalyvauti nuotoliniame darbo pokalbyje su darbuotojų atrankos komanda';

export function slotStory(components, template) {
    return (args) => ({ components, setup: () => ({ args }), template });
}
