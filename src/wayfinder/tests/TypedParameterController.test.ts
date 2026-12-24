import { expect, expectTypeOf, test } from "vite-plus/test";
import {
    active,
    optional,
    price,
    reference,
    role,
    show,
} from "./.generated/actions/Hypervel/Tests/Wayfinder/Fixtures/Controllers/TypedParameterController";

// REMOVED: the model binding key forms, such as show.url({ id: 1 }) and { user: { active: false } } -
// Hypervel has no route model binding. A parameter takes the route value, typed from the action parameter
// of the same name.

test("takes the route value in every argument shape", () => {
    expect(show.url(1)).toBe("/users/1");
    expect(show.url({ user: 1 })).toBe("/users/1");
    expect(show.url([1])).toBe("/users/1");
});

test("treats null as an omission", () => {
    expect(show.url()).toBe("/users/42");
    expect(show.url([])).toBe("/users/42");
    expect(show.url([undefined])).toBe("/users/42");
    expect(show.url({ user: undefined })).toBe("/users/42");
    expect(show.url(0)).toBe("/users/0");
    expect(show.url([0])).toBe("/users/0");
    expect(show.url({ user: 0 })).toBe("/users/0");
    expect(show.url(null)).toBe("/users/42");
    expect(show.url([null])).toBe("/users/42");
    expect(show.url({ user: null })).toBe("/users/42");
    expect(optional.url([])).toBe("/optional-users");
    expect(optional.url([undefined, undefined])).toBe("/optional-users");
    expect(optional.url([0, "0"])).toBe("/optional-users/0/0");
    expect(optional.url([7, "active"])).toBe("/optional-users/7/active");
    expect(optional.url({ user: null })).toBe("/optional-users");

    expect(() => active.url(null as never)).toThrow(
        "Missing required route parameter: user.",
    );

    // @ts-expect-error Required route parameters cannot be null.
    expectTypeOf(active.url).toBeCallableWith(null);
});

test("types a parameter from the action parameter of the same name", () => {
    expect(price.url("12.50")).toBe("/users/price/12.50");

    // @ts-expect-error A string parameter does not take a number.
    expectTypeOf(price.url).toBeCallableWith(12.5);

    expect(active.url(true)).toBe("/users/active/1");
    expect(active.url({ user: false })).toBe("/users/active/0");

    // @ts-expect-error A bool parameter does not take a string.
    expectTypeOf(active.url).toBeCallableWith("yes");

    expect(reference.url("external")).toBe("/users/reference/external");
    expect(reference.url(42)).toBe("/users/reference/42");

    // @ts-expect-error An int|string parameter does not take a boolean.
    expectTypeOf(reference.url).toBeCallableWith(true);

    expect(role.url("admin")).toBe("/users/role/admin");
    expect(role.url({ role: "member" })).toBe("/users/role/member");

    // @ts-expect-error An enum parameter takes only its case values.
    expectTypeOf(role.url).toBeCallableWith("owner");
});

test("validates optional gaps", () => {
    expect(() =>
        optional.url({
            user: undefined,
            filter: "active",
        }),
    ).toThrow("Unexpected optional parameters missing");
});
