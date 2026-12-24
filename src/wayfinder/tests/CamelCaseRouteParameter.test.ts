import { expect, expectTypeOf, test } from "vite-plus/test";
import { show } from "./.generated/actions/Hypervel/Tests/Wayfinder/Fixtures/Controllers/AuditEntryController";

test("types a snake_case route parameter from its camelCase action parameter", () => {
    expect(show.url({ audit_entry: 1 })).toBe("/audit-entries/1");
    expect(show.url([1])).toBe("/audit-entries/1");
    expect(show.url(1)).toBe("/audit-entries/1");

    // @ts-expect-error The action declares an int, so the parameter does not take a string.
    expectTypeOf(show.url).toBeCallableWith("1");
});
