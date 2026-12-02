import { test, expect } from "@playwright/test";
test("review a synthetic opportunity and release its reservation", async ({
    page,
}) => {
    await page.goto("/");
    await expect(
        page.getByRole("heading", { name: "Overview", exact: true }),
    ).toBeVisible();
    await page.getByRole("button", { name: "Uncut Skill Gem" }).click();
    await page.getByRole("button", { name: "Queue for review" }).click();
    await expect(
        page.getByRole("button", { name: "Release from queue" }),
    ).toBeVisible();
    await page.getByRole("button", { name: "Execution queue" }).click();
    await page.getByRole("button", { name: "Uncut Skill Gem" }).click();
    await page.getByRole("button", { name: "Release from queue" }).click();
    await expect(
        page.getByRole("button", { name: "Queue for review" }),
    ).toBeVisible();
});
