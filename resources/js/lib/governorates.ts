type Translate = (key: string, replacements?: Record<string, string | number>, fallback?: string) => string;

const GOVERNORATES: { value: string; ar: string; en: string }[] = [
    { value: "damascus", ar: "دمشق", en: "Damascus" },
    { value: "rural_damascus", ar: "ريف دمشق", en: "Rural Damascus" },
    { value: "aleppo", ar: "حلب", en: "Aleppo" },
    { value: "homs", ar: "حمص", en: "Homs" },
    { value: "hama", ar: "حماة", en: "Hama" },
    { value: "latakia", ar: "اللاذقية", en: "Latakia" },
    { value: "tartus", ar: "طرطوس", en: "Tartus" },
    { value: "idlib", ar: "إدلب", en: "Idlib" },
    { value: "daraa", ar: "درعا", en: "Daraa" },
    { value: "sweida", ar: "السويداء", en: "As-Suwayda" },
    { value: "quneitra", ar: "القنيطرة", en: "Quneitra" },
    { value: "deir_ez_zor", ar: "دير الزور", en: "Deir ez-Zor" },
    { value: "raqqa", ar: "الرقة", en: "Raqqa" },
    { value: "hasakah", ar: "الحسكة", en: "Al-Hasakah" },
];

export function governorateOptions(t: Translate): { value: string; label: string }[] {
    const english = typeof document !== "undefined" && document.documentElement.lang === "en";
    return GOVERNORATES.map((item) => ({
        value: item.value,
        label: t(`smes.location.${item.value}`, undefined, english ? item.en : item.ar),
    }));
}

export function governorateLabels(t: Translate): Record<string, string> {
    return Object.fromEntries(governorateOptions(t).map((item) => [item.value, item.label]));
}
