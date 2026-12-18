# Affiliate experience

## Screens and data

- `/affiliates`: shared public header/footer with section navigation, three steps, settings-driven commission and estimator, benefits, illustrative dashboard, resource format examples, transparency, eight FAQs, disclosure template and final CTA.
- `/affiliates/terms`: the existing program conditions, with current public settings. No new rates, payout dates or eligibility policy were introduced.
- `/user/settings/affiliate`: real referral link, five statistics, latest five referrals, existing payout details, requests and commission history.
- `/user/settings/affiliate/materials`: published materials, title search, categories, preview and download. Authentication is required for every file request.
- `/admin/affiliates/materials`: upload, edit, publish/unpublish, preview and confirmed delete through the existing admin layout and controls.

## Reusable component specifications

| Component | Source / behavior |
| --- | --- |
| Cards | Existing `card-v` / `settings-box` in the account area, `tl-feature-card` on the public page. Shared theme surfaces, borders and radii. |
| Buttons | Existing `ldp-btn-gradient`, `ldp-btn-outline`, `btn-primary` and `btn-outline-primary`. Visible focus outlines; existing hover feedback. |
| Affiliate tabs | `user/settings/partials/affiliate-tabs.blade.php`. Native links, active underline and `aria-current=page`; no JS-only navigation. |
| Statistics | `affiliate-stats`: adaptive grid, five real values from the existing controller. Two columns on mobile; long currency values wrap. |
| Dashboard preview | `landing/partials/affiliate-dashboard-preview.blade.php`. Compact and expanded versions; statistics and activity are illustrative demo data. Both previews show the signed-in user's actual referral URL, or a non-attributing example URL for guests. Copy labels and notes distinguish the two. |
| Accordions | Shared Bootstrap / `tl-faq` pattern. Eight landing FAQs; the full conditions are a reused partial on the terms page. |
| Material cards | `affiliate-material-card`: protected thumbnail or PDF icon, category, metadata, preview and original download. Official originals cannot be edited by affiliates. |

## States and responsiveness

- Search submits via GET and shows an accessible loading message. Filters and pagination survive navigation. Empty library and no-match states have useful actions.
- Missing thumbnails show an unavailable message; missing original files return 404. Unpublished and deleted files cannot be downloaded through their former user routes.
- Admin upload failures use inline invalid styles and a validation summary; saves/deletes show success messages. Existing admin delete confirmation is reused.
- Public layouts stack below 768px; benefit grids reduce at tablet width; material grids use 3/2/1 columns. Account navigation is preserved, with Affiliate immediately after Exchange.
- Public affiliate pages default to light only when no explicit preference is saved. The shared theme system continues to honor saved light/dark choices. Other pages retain their current defaults.

## Files and deployment

- Run migration `2026_11_23_000001_create_affiliate_materials_table.php` (already applied locally).
- Materials and thumbnails use the private `local` disk under `storage/app/affiliate-materials`, never the public disk. Protect the Laravel storage directory at the web server as usual.
- Creative types: PNG, JPG/JPEG, WEBP, PDF, up to 20 MB. Optional thumbnails: PNG, JPG/JPEG, WEBP, up to 2 MB and 6000 x 6000 px. PHP/web server upload limits must also permit the desired size.
- New material records default to unpublished. An admin must upload and publish approved artwork; the library is intentionally not seeded with invented materials.
- Build with `npm run build` from `Application/`. Keep the three directly served affiliate assets synchronized with `Application/public/assets/`.
- Public resource cards show example formats only; they do not expose restricted files. The existing Contact footer link remains controlled by the site's contact-page setting.

## Focused verification

`php vendor/phpunit/phpunit/phpunit --configuration phpunit.xml --filter="AffiliateLandingPageTest|AffiliateFeatureTest|AffiliateSystemTest|AffiliatePayoutRequestServiceTest|AffiliateMaterialsTest"`

`node tests/Browser/ThemePreferenceTest.mjs`

Security and storage tests use disposable SQLite data and fake storage. The browser regression script was updated for the new layout; current visual acceptance uses the connected Chrome browser.
