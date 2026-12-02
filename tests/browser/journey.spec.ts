import { test, expect } from "@playwright/test";
test("record a complete manual position and review paper outcomes", async ({
    page,
}) => {
    test.skip(
        !process.env.DISPOSABLE_DEMO,
        "Uses a disposable seeded database.",
    );
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto("/");
    await page
        .getByRole("button", { name: "Opportunities", exact: true })
        .click();
    await page
        .getByRole("button", { name: "Greater Essence", exact: true })
        .click();
    await expect(
        page.getByText(/Verify|Check current in-game ask/).first(),
    ).toBeVisible();
    await page.getByRole("button", { name: "Queue for review" }).click();
    await page.getByRole("spinbutton").fill("4");
    await page.getByRole("button", { name: "Record fill" }).click();
    await page.getByRole("button", { name: "Portfolio", exact: true }).click();
    await page.getByRole("button", { name: "Greater Essence" }).click();
    await page.getByRole("spinbutton").fill("5");
    await page.getByRole("button", { name: "Record fill" }).click();
    await page
        .getByRole("button", { name: "Performance", exact: true })
        .click();
    await expect(page.getByRole("cell", { name: "168 h" })).toBeVisible();
    expect(
        await page.evaluate(
            () => document.documentElement.scrollWidth <= window.innerWidth,
        ),
    ).toBeTruthy();
});
