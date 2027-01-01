import { cleanup, render, screen, waitFor } from "@testing-library/react";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { PwaInstallPrompt } from "./PwaInstallPrompt";

vi.mock("../../Hooks/useT", () => ({
    useT: () => (key: string, _params?: unknown, fallback?: string) => fallback ?? key,
}));

function mockMatchMedia(standalone = false) {
    window.matchMedia = vi.fn().mockImplementation((query: string) => ({
        matches: query.includes("display-mode: standalone") ? standalone : false,
        media: query,
        addEventListener: vi.fn(),
        removeEventListener: vi.fn(),
        addListener: vi.fn(),
        removeListener: vi.fn(),
        dispatchEvent: vi.fn(),
        onchange: null,
    }));
}

beforeEach(() => {
    mockMatchMedia(false);
});

afterEach(() => {
    cleanup();
});

it("shows the install message inside the app on a phone that has not installed it", async () => {
    render(<PwaInstallPrompt />);

    await waitFor(() => {
        expect(screen.getByRole("dialog")).toBeTruthy();
    }, { timeout: 2500 });
    expect(screen.getByText("pwa.install.title")).toBeTruthy();
    expect(screen.getByText("pwa.install.cta")).toBeTruthy();
    expect(screen.queryByText("pwa.install.got_it")).toBeNull();
});

it("keeps the Android install button until the native prompt is unavailable", async () => {
    render(<PwaInstallPrompt />);

    await waitFor(() => {
        expect(screen.getByText("pwa.install.cta")).toBeTruthy();
    }, { timeout: 2500 });

    await new Promise((resolve) => window.setTimeout(resolve, 4200));

    expect(screen.getByText("pwa.install.cta")).toBeTruthy();
    expect(screen.queryByText("pwa.install.android_manual_body")).toBeNull();
}, 10000);

it("shows the install message again after it was closed on the previous page", async () => {
    const { unmount } = render(<PwaInstallPrompt />);

    await waitFor(() => {
        expect(screen.getByRole("dialog")).toBeTruthy();
    }, { timeout: 2500 });

    screen.getByRole("button", { name: "pwa.install.later" }).click();
    await waitFor(() => {
        expect(screen.queryByRole("dialog")).toBeNull();
    });

    unmount();
    render(<PwaInstallPrompt />);

    await waitFor(() => {
        expect(screen.getByRole("dialog")).toBeTruthy();
    }, { timeout: 2500 });
});

it("shows the install message on a wide desktop screen", async () => {
    render(<PwaInstallPrompt />);
    await waitFor(() => {
        expect(screen.getByRole("dialog")).toBeTruthy();
    }, { timeout: 2500 });
});

it("does not show the install message after the app is already installed", async () => {
    mockMatchMedia(true);
    render(<PwaInstallPrompt />);
    await new Promise((resolve) => window.setTimeout(resolve, 1400));

    expect(screen.queryByRole("dialog")).toBeNull();
});
