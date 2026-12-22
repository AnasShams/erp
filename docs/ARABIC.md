# Arabic and right-to-left

**How it works**
- The language is chosen with the link at the bottom of the sidebar (or under the sign-in form) and kept in a browser cookie (`locale`: `en` or `ar`). `SetLocale` reads it on every request. Arabic sets `<html lang="ar" dir="rtl">`.
- Every screen text is written as `__('English text')`; `lang/ar.json` holds the Arabic. A missing key simply shows the English, so nothing breaks.
- `public/css/erp.css` uses logical properties (`inset-inline-start`, `text-align:start`, ...), so the layout mirrors by itself. Charts and email/number fields stay left to right.
- Validation messages: `lang/ar/validation.php` (the rules this app uses; others fall back to English). Sign-in messages: `lang/ar/auth.php`.

**Adding or changing text**
1. Write it as `__('Your text')` in the view or controller (`__('Hello :name', ['name' => $x])` for values).
2. Add the same key to `lang/ar.json`, keeping every `:placeholder`.
3. `tests/Feature/ArabicTest.php` fails if a `__('...')` text in the views or controllers has no Arabic, or if placeholders differ.
4. Texts that are not `__('literal')` in code (navigation names in the layout, statuses, role and permission names in `config/erp.php`) are not found by that test: add them to `lang/ar.json` by hand.

**Not translated yet (shows English)**
- Data people type or that the system seeds: the chart-of-accounts names, product and customer names, audit-log details.
- Error messages built from several parts at run time (some `DomainException` texts with numbers in them).
- Email notifications (invitation) and the platform owner portal.
- The printed invoice is always bilingual ("English / Arabic" on every label, left to right), whatever language the person printing reads. Typed data (customer, item names, credit-note reasons) stays as entered. The ZATCA QR and the "not accepted yet" warning are unchanged.
- Numbers and dates stay in Western digits (1, 2, 3), the usual choice for Saudi business documents.
- Arabic web font: none is bundled; the browser's own Arabic font is used. Bundle IBM Plex Sans Arabic (free licence) when you want the same look on every device.
- The language is per browser, not per user account (needs a `users.locale` column).
