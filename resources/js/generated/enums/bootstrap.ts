// Сгенерировано командой php tools/enums/generate.php.

export const LocaleDirection = {
    LeftToRight: "ltr",
    RightToLeft: "rtl",
} as const;
export type LocaleDirection = (typeof LocaleDirection)[keyof typeof LocaleDirection];

export const TranslationPermission = {
    View: "translations.view",
    Create: "translations.create",
    Edit: "translations.edit",
    Review: "translations.review",
    Approve: "translations.approve",
    Publish: "translations.publish",
    Restore: "translations.restore",
    Import: "translations.import",
    Export: "translations.export",
    MachineTranslate: "translations.machine_translate",
    ManageLanguages: "translations.manage_languages",
    ManageGlossary: "translations.manage_glossary",
    ManageProviders: "translations.manage_providers",
    ManageSettings: "translations.manage_settings",
} as const;
export type TranslationPermission = (typeof TranslationPermission)[keyof typeof TranslationPermission];

