# Interface design decisions

Reached with the UI/UX Pro Max design search (style, colour, typography, chart and UX guideline domains) and the frontend UI engineering checklist. Everything below is implemented in `public/css/erp.css` and the Blade layouts; change a value there, not in individual pages.

## Direction
A quiet, enterprise finance tool: **Minimalism / Swiss style**. Content first, flat surfaces, hairline borders, one accent. It should look like accounting software a business trusts, not a template.

What was removed because it reads as generic: the indigo/purple palette, gradient logo, big rounded cards, layered shadows, coloured top bars on stat tiles, pill buttons.

## Tokens
| Role | Value | Use |
|---|---|---|
| Ink | `#0f172a` | body text, sidebar |
| Muted | `#475569` | secondary text (7:1 on white) |
| Primary | `#1e3a8a` | buttons, links, active state, sales series |
| Accent | `#a16207` | active-item marker, purchases series, used sparingly |
| Background | `#f8fafc` | page |
| Surface | `#ffffff` | cards, tables |
| Line | `#e2e8f0` / `#cbd5e1` | borders, input borders |
| Danger / OK | `#b91c1c` / `#15803d` | errors, paid |
Radius: 6px everywhere (4px on badges). Spacing: 4px scale (4, 8, 12, 16, 24, 32). Shadows: none, except the floating assistant. Motion: 120ms colour changes only, switched off under `prefers-reduced-motion`.

## Type
IBM Plex Sans (financial, built for data), self-hosted from `public/fonts` so no page depends on a third party; system fonts as fallback. Body 14px, tables 13px, tabular figures for every amount, page title 22px / 600, section title 15px / 600.

## Layout and behaviour
- Left navigation grouped Trade / Accounting / Settings, active item marked with a gold bar. Under 800px it collapses behind a Menu button.
- Dashboard: one KPI strip (not a grid of separate cards), one chart, then working lists.
- Tables: header row on a tinted band, right-aligned tabular numbers, row hover, empty states centred with plain guidance, horizontal scroll on narrow screens.
- Forms: labels above fields, visible focus ring, errors in text next to the field and announced (`role="alert"`) in the banner.
- Status is never colour alone: every badge has a dot and the word.
- 44px touch targets on small screens; keyboard focus always visible; contrast at least 4.5:1.
- Charts: two series maximum, direct legend, values in tooltips, plain data table elsewhere on the page.

## Not done (on purpose)
Dark mode, sidebar icons, user-chosen themes, Arabic/right-to-left (planned last; the CSS uses logical-friendly flex layouts so it can be added).
