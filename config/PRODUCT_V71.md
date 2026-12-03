# Watermark Studio v7.1 — product alignment

Released 23 November 2026. This release presents the merged application as one product with four steps: **Remove → Repair → Brand → Deliver**. It retains PHP/MySQL, Laragon and the two supervised processing engines.

## Website and studio

- Original forest-green, glass and editorial design, responsive navigation, original landscape imagery and accessible interactive illustrations.
- Dedicated sections explain image/video watermark removal, automatic supported video repair, adding logos/text/QR watermarks, captions, export formats and review delivery.
- The interactive hero is explicitly an illustration, not a fabricated processing result.
- `app/features.php` is the shared source for the public feature catalogue and authenticated All tools directory: 25 entries, grouped and searchable. Administrator-only tools are filtered from ordinary creators' studio directories; the API still independently enforces permissions.
- Direct links lead to single image/video branding, video batches, captions, downloads and review tools. Sign-in returns to the selected tool, including former branding entry fragments. Only recognized local destinations are accepted.
- Settings and administrator links in the branding editor use the canonical account screens, including direct URL entry.
- Results & downloads separates cleaned results, branded exports and ZIP archives, with an Add your watermark action on each available cleanup result.
- Your team explains the difference between subscription membership and project collaboration, and links to shared templates, private reviews and client review links.
- Team and private-review invitations now provision an explicit branding profile for an enabled existing product account. The invitee does not need to open the editor first. Ownership and role checks happen before provisioning.
- Captions displays the models actually installed, rather than always claiming Medium is installed.

The existing 200-video weekly default, configurable email/IP allowances, single shared credit count, automatic cleanup and video care, and retention of the latest 20 cleaned videos are unchanged. Older cleaned outputs and their uploaded sources are deleted by the retention policy. Branding assets and exports have separately configurable storage rules.

## Verification

105 behavioral assertions passed on the development installation:

| Check | Assertions | Coverage |
|---|---:|---|
| `tests/onboarding-flow.cjs` | 23 | Video tab, signup popup, retained selections, sign-in, real API upload, automatic start and usage UI |
| `tests/automatic.php` | 29 | Supplied sample video, detection, supported repair, real changing frame previews, decode verification, credits and privacy |
| `tests/suite-v7.php` | 23 | Shared login, exact clean-to-brand transfer, editable logo layers, real FFmpeg export, downloads and no double charge |
| `tests/onboarding-mfa.php` | 7 | Runs the MFA browser-script harness with real auth/upload APIs |
| `tests/reframe-v71.php` | 13 | Shared catalogue, regular creator allowance, new teammate/reviewer provisioning and permission/disabled-account rejection |
| `tests/suite-routes.cjs` | 10 | Tool return destinations, old entry fragments, account forwarding and unsafe destination rejection |

The onboarding harness simulates the DOM but uses shipped browser code and real local PHP APIs. Actual browser checks additionally cover desktop and 390-pixel mobile layouts, menu, video selector, all 25 public feature entries, search, interactive removal/repair/branding illustrations, captions after sign-in, direct account settings and the collaboration hub. Core render checks used the real worker and encoders. This release does not claim every pre-existing advanced editor feature or optional external service was individually retested.

Run the actual release commands from the project root:

```powershell
php tests/automatic.php
php tests/suite-v7.php
php tests/reframe-v71.php
node tests/suite-routes.cjs
node tests/onboarding-flow.cjs
php tests/onboarding-mfa.php
```

These integration tests require the isolated `watermark_remover_v2_dev` database and development HTTP server on port 8097. They are not production smoke tests. The MFA PHP test launches its Node harness and removes its own temporary fixture; do not invoke that Node harness a second time independently.

## Local update and hosting

`bin/deploy-v71.ps1` updates an explicit code/asset allowlist, verifies backup and deployed hashes, and compares hashes of existing accounts, project records, media and keys before/after. It does not migrate the database. Copies of overwritten code and the rollback manifest are saved under `C:\laragon\backups\watermark-studio-unified\v71-code-<timestamp>`. On a copy or preservation failure it restores the original code. The prior full v7 migration backup remains available.

For a manual rollback, enable maintenance, restore files whose manifest entries have `existed: true`, and remove only newly introduced files whose entries have `existed: false`, resolving each path under the named application root. Clear maintenance after verification. No database restore is needed for this presentation release.

The current package is `watermark-studio-v7.1-hosting.zip`, with a `.sha256` checksum. It excludes private configuration, keys, uploaded customer media, local processing binaries and caption model files. `bin/verify-package.py` checks exclusions, required files and ZIP integrity. Follow `DEPLOY_HOSTING.md` and `UNIFIED_V7.md` for dependencies and migration. Do not run the workstation-specific Laragon deployment script on a hosting server.

Live billing, SMTP, domain/HTTPS and optional cloud connections still need operator configuration. Prices remain “Coming soon” until configured. Linux/Docker execution was not tested on this Windows workstation; perform staging renders, caption transcription and restore verification on the selected host before public launch. Automatic repair cannot reconstruct missing footage or guarantee correction of every glitch; uncertain watermark detection is reported for review.

## Live release confirmation

The Laragon release passed 29 live checks for page/asset availability, feature metadata, redirects, authentication guards, private-file protection, quotas, encoders, caption model presence and both worker heartbeats. Syntax checks passed for 164 PHP/JavaScript files. Preservation checks confirmed 10 table hashes and 70 media/configuration/key file hashes were unchanged. The code backup for this release is `C:\laragon\backups\watermark-studio-unified\v71-code-20261123-214315`.

## Original visual asset

- Mode: new image generation with the built-in image generation tool; no reference image or editing pass.
- Website asset: `public/assets/studio-landscape.png`.
- Saved source: `C:\Users\revut\.codex\generated_images\01a1f127-6ba2-7720-ae1d-a383f920ac76\exec-5cc183b4-020d-46dd-a664-74b4b6b8a27c.png`.
- Prompt: “Create one original photographic website showcase asset, no text, no watermark, no logos, no UI, no border. Landscape 16:10 composition, high-end editorial travel photograph shot on medium format: an emerald and turquoise alpine lake nestled below steep forested mountains, a small architectural timber cabin far on the right shore, sunlight catches lake mist in the early morning, deep pine green shadows and warm honey light on rock faces, elegant cinematic color grading, exceptional natural detail but quiet composition. Large calm lake area in the bottom half suitable for overlaying interface examples. No people, no brands, not an exact real location. This is imagery for a premium video/image editing SaaS demonstration. Real photography aesthetic, not vector, not 3D render. Save the generated asset for integration into the current local website project.”

The SAMPLE and fictional FIELD NOTES overlays are HTML/CSS illustrations. They are not part of the generated artwork and do not imply a real customer endorsement.
