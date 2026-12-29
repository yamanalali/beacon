import { vi } from "vitest";

// Components are rendered without an Inertia page, so translations come from the Arabic dictionary.
vi.mock("./Hooks/useT", async (importOriginal) => {
    const actual = await importOriginal<typeof import("./Hooks/useT")>();
    const arabic = (await import("../../lang/ar.json")).default as Record<string, unknown>;

    return {
        ...actual,
        useT: () => (key: string, params?: Record<string, string | number>, fallback?: string) =>
            actual.translate(arabic, key, params, fallback),
    };
});
