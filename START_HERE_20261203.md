# Revupix — install the complete SaaS application files

> For the newer upload/MariaDB bug-fix release **20261203.1**, start with `START_HERE_MEDIA_FIX_20261203.md`. The instructions below describe the earlier 20261202.2 distribution and its separate SaaS/cloud database upgrade; that upgrade is not a fix for missing FFprobe or old SQL query syntax.

**Package:** Revupix_SaaS_FULL_CODE_20261203.zip  
**Prepared:** 3 December 2026  
**Application code version:** 20261202.2

This package contains the full application source, including `bin/create-demo-workspaces.php`, its backend dependencies, the owner console, landing-page changes and the three themes. It repackages the existing SaaS release with the exact SQL for your supplied database export and these clearer deployment instructions. It does not claim a new application version or a change already deployed to your hosting.

## Why the script and screens were missing

The earlier `Revupix_Complete_Update_20261202.zip` contains the first creator/organization update. It does not contain the demo-account script, SaaS owner console or theme assets. The later `Revupix_SaaS_Update_20261202.zip` contains them. Use this clearly named **FULL_CODE** package for the deployment.

Importing SQL adds database structures. It does not copy PHP, JavaScript or CSS files onto the server. The full code and the database update are separate installation steps.

## 1. Merge this ZIP into the live application root

Back up the existing application and database. Pause uploads and stop the current workers while replacing code and applying any pending database changes.

Extract the ZIP into the existing application root: the directory that already contains `app/`, `bin/`, `config/`, `modules/`, `public/` and `worker/`. If those directories are directly inside `public_html`, extract there. The ZIP has no enclosing project folder. Replace the supplied code files; keep the existing installation directory.

Do not extract the entire application into its `public/` directory or into a new nested `Revupix_SaaS_FULL_CODE_20261203/` directory. That creates a second copy instead of updating the copy your domain serves.

Preserve your existing installation files, which are excluded from the ZIP:

- `config/local.php` and `config/app.key`.
- `config/hosting.php` and `config/hosting-owner.php`, if present.
- `modules/brand/config/auth.key`.
- Live media, sessions, logs and backups inside `storage/` and `modules/brand/storage/`.
- Environment secrets, installed media binaries and speech models.

After extracting, verify these files in the hosting file manager:

| Path relative to the application root | Purpose |
|---|---|
| `bin/create-demo-workspaces.php` | Creates the five validation accounts through PHP CLI |
| `app/saas-owner.php` | Owner-only provisioning and complimentary grants |
| `app/saas-api.php` | Owner-console API actions |
| `public/assets/saas-console.js` | Owner workspace and its settings screens |
| `public/assets/saas-themes.css` | Paper, Ivory and Midnight themes |
| `public/assets/saas-themes.js` | Theme selection and persistence |
| `public/app.php` | Updated studio entrypoint that loads the owner console |
| `public/index.php` | Updated public landing page |

The CLI script depends on the rest of this source update. Copying that one PHP file into the older application is insufficient.

## 2. Apply the matching database change if still pending

Use **database/u328475485_watermark_phpmyadmin_update.sql** for the MariaDB database in the export you supplied. The earlier workspace migration is already installed in that export.

In phpMyAdmin select **u328475485_watermark**, choose **Import**, select this `.sql` file and run the full import. If this exact update already completed successfully, skip this step. The final result must show the workspace prerequisite as **OK** and both `saas` and `cloud` stages as **APPLIED**. Stop at the first SQL error if one occurs.

This patch contains no `PREPARE`, `EXECUTE`, session variables or stored routines. It adds the five missing account/organization columns, three tables and indexes, then records two schema markers after structural checks. Existing account credentials, subscriptions and provider settings are preserved. It does not create the demo accounts.

Do not import `database/schema.sql` over the current database. The older `database/u328475485_watermark_update.sql` remains included as historical source; it is not the selected patch for your supplied export. An Excel review workbook is documentation, not the schema-update file.

An alternative is the authenticated `upgrade.php` page in the app's public directory: sign in as the existing product owner and choose **Apply SaaS update**. Use one upgrade path.

## 3. Open the actual owner workspace

Sign in with the existing product-owner account. Your supplied database export contains one active product owner, with numeric user ID **1**. Organization administrators do not receive the SaaS-owner controls.

The new sidebar entry is **Owner workspace**. Its Accounts page is the current studio URL with `#admin/saas/accounts` as the fragment. Replace any existing fragment instead of appending a second `#`.

| Web-server document root | Studio path and owner Accounts page |
|---|---|
| Full application root, such as `public_html/` with both `app/` and `public/` | `/public/app.php#admin/saas/accounts` |
| The application's `public/` directory | `/app.php#admin/saas/accounts` |

Keep your existing URL prefix if the application is installed in a subdirectory.

Open **Owner workspace → Accounts → Validation accounts → Create demo accounts**. This is the browser alternative to the command below; SSH is not required for account creation. Confirm with the existing owner credentials when prompted.

## 4. CLI alternative: use owner ID 1

Run this from the application root, after installing the full source and applying the pending schema update:

```bash
php bin/create-demo-workspaces.php --owner-id=1 --create
```

The ID is based on the database export you supplied. Use the ID of the actual existing product owner if your live database differs. `OWNER_USER_ID` in older instructions was a placeholder, not a literal argument.

The file is CLI-only. Opening `/bin/create-demo-workspaces.php` in a browser can return 403 or 404 by design. Use the hosting file manager or terminal to check that it exists.

Either the browser action or CLI command creates the same set:

- One individual creator.
- Sample Studio One, with an organization administrator and one creator.
- Sample Studio Two, with an organization administrator and one creator.

There are five separate temporary passwords, displayed once. Save them when shown; each account must change its password at first sign-in. Use **Accounts → Reset password** if credentials were not saved. An already-created demo set is not created again.

These accounts receive owner-issued unlimited video-count grants with five seats per organization, two concurrent tasks and 20 GiB storage per member. Video-duration and dimension limits still apply. The grants remain until revoked; the owner can change access through **Access grants**. Unlimited video counts do not remove the server's processing or storage capacity limits.

## 5. Confirm that the live page is loading the new code

Open the actual studio page and use **View page source**. Search for:

```text
assets/saas-console.js?v=20261202.2
```

The page should also load `saas-themes.css` and `saas-themes.js` with the same version. If these references are absent, the server is still serving an older entrypoint, another installation directory or cached server output. Recheck the domain's document root and the files replaced there.

If the references are present, check that those asset URLs load successfully, then hard-refresh the studio and sign in as the product owner. A missing owner menu under an organization-member login is expected.

The existing dark theme remains the default. Open **Owner workspace → Appearance** and select **Paper** or **Ivory** to set a light site default. A saved personal browser theme takes precedence on that browser; use its theme selector to change it too.

The owner console includes **Overview, Accounts, Access grants, Email delivery, Payments, Cloud storage, Appearance, Processing setup and Site settings**. Real SMTP, payment and storage connections require your provider details in those screens.

## 6. Resume workers and validate on the host

Restart the installation's existing worker service or supervisor after the code and database update. Do not start a duplicate supervisor. The unified supervisor entrypoint is `worker/suite.php`.

With PHP CLI available, the bundled host checks are:

```bash
php bin/lint-release.php
php bin/check-workspaces.php
php bin/check-saas.php
```

The first parses PHP without executing application logic; the other two inspect the deployed installation. Validate the landing page, owner console, one creator login, one organization login, and an actual short media export before reopening normal traffic. Provider settings must be tested against your own configured services.

## What was verified before this handoff

The full code archive was checked for the required PHP/JavaScript/CSS files, complete manifest hashes, valid ZIP contents, the exact matching SQL, consistent embedded editor assets and exclusion of private installation files. The underlying SaaS release passed 15 Node source/VM suites and 27 JavaScript syntax checks. The tailored database patch passed 18 source/schema checks against your export.

PHP, a MySQL/MariaDB server and a working browser runtime were unavailable in the preparation environment. These checks do not establish live PHP execution, a completed database import, visual rendering or successful provider/media operations. No files or database records on your hosting were changed by preparing this ZIP.
