# WCAG 2.2 AA Accessibility Plan

**Goal:** the public calculator (`/`, `/en/`, `/el/`, form and results) meets WCAG 2.2 AA. The Filament admin is out of scope.

**Source:** the manual audit of 2026-12-10. Contrast was computed from the theme colours, keyboard and reflow were checked in the browser at 320px, and the markup was read. No automated scan (axe) was run yet.

**Branch:** `wcag-2.2`

**Plane:** the "WCAG 2.2 accessibility" module in the ELEC project (ELEC-14 to ELEC-24; the costs-column follow-up is ELEC-25, outside the module). Plane holds the status; the checkboxes below are as they stood when it was synced on 2026-12-15 and are not kept up to date.

## Constraints

- Run everything through Sail: `vendor/bin/sail artisan test --compact <file>`, `vendor/bin/sail bin pint --dirty --format agent`, `vendor/bin/sail npm run build`.
- Every user-facing string needs a Greek entry in `lang/el.json`.
- Both themes: each colour change is checked in light and dark.
- Don't change the look of the light theme beyond what a fix needs.

## Tasks

### 1. Make the tour trigger a button (2.1.1, 4.1.2)

- [x] "How to use the Calculator" (`#tour` in `calculator/calculator.blade.php`) is a `div` with a click handler, unreachable by keyboard. Make it a `<button type="button">` with a visible focus style; keep its look.

### 2. Form field boundaries at 3:1 (1.4.11)

- [x] Text boxes and drop-downs: light `border-gray-300` on white is 1.47:1; dark `night-600` on `night-700` and `night-800` is under 1.7:1. Darken the borders to at least 3:1 against both the field and the band behind it, in both themes.

### 3. Chart total contrast (1.4.3)

- [x] The total in the doughnut (`#36a2eb`, 25px bold) is 2.79:1 on white. Use a darker blue in light mode (dark mode passes at 6.23:1).

### 4. Show validation errors (3.3.1, 3.3.3)

- [x] No template prints `$errors`, so a rejected form comes back silently. Show each error next to its field, tie it to the field with `aria-describedby` and `aria-invalid`, and add a summary at the top of the form. Feature test: an invalid POST shows the error.

### 5. Text alternatives (1.1.1)

- [x] The chart `<canvas>` has no text alternative: hide it from assistive technology (the table next to it holds the same data) or give it a label with the total.
- [x] The tour's bill screenshots for Consumption and Returned Solar Power have the alt text "Date". Give each a proper description.
- [x] The decorative calculator icon in the header has `alt="Calculator"`; make it `alt=""`.

### 6. Structure (1.3.1)

- [x] The page has no `<header>` or `<main>`: add them (`<footer>` exists).
- [x] The cost breakdown table has no header cells: give each row a `<th scope="row">` and the table a caption or label.

### 7. Recommended, not required

- [x] After Calculate, take the visitor to the results (anchor or focus), so screen-reader users learn that they appeared. Done: the form posts to `#results` and the results heading takes focus.
- [x] Changing the tariff clears every number typed in. Keep the values instead. Done: the hidden fieldset is disabled instead of cleared, and which fieldset shows now follows the selected tariff (a tariff 02 form that came back with errors used to show the 01 fields).

### Follow-up found on the way (not accessibility)

- [ ] The `create_costs_table` migration still creates a required `public_service_obligation` column that production doesn't have and the `Cost` model never fills, so adding a cost fails on a fresh install. Add a migration that drops it when present (`Schema::hasColumn`). The calculator tests work around it with `forceFill`.

### 8. Verify

- [ ] Automated scan (axe) of the form and results pages in both themes, when it can be run.
- [ ] Keyboard-only pass: every control reachable, visible focus, logical order. Partly done: tour button reached and opened by keyboard, focus moves into the tour.
- [ ] Screen-reader pass (Orca or NVDA) of the form, an error, and the results.
