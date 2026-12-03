# Creator, organization and team setup

This update keeps the existing Core PHP/MySQL architecture. One account can belong to one organization at a time. A creator can create an organization later, and a member can return to a personal creator workspace by leaving. The organization owner must transfer ownership before leaving.

## Apply the database update

Use the administrator's **Apply database update** page included in this release, or run the following from the application root:

```sh
php bin/migrate-workspaces.php
```

The migration adds columns and indexes, records `workspace_schema_version = 1`, and creates a General creative team for existing organizations whose active owner is still a member. Existing active organization members join that team. It preserves existing users, personal files, billing records, purchased seat counts and independent creative teams. Repeating the migration does not create duplicate teams or reset settings.

The migration does not replace `config/local.php`, encryption keys, uploads or output files. New workspace endpoints return an explicit upgrade-required response until all required columns are present. Existing sign-in remains available so an administrator can perform the upgrade.

## Creator setup

Creators can set their full name, workspace display name and time zone. The completion state is stored on the account. New registration creates the account and its selected creator/organization setup in one transaction, so invalid organization data does not leave a partially registered account.

## Organization setup

An organization profile contains its display name, legal name, website, industry, country, time zone, description and billing email. The billing email is available through organization management only; common account responses do not expose it to members.

New organizations receive five starter collaboration seats, including the owner. These seats do not grant a paid video allowance. Existing organizations retain their current seat count; their existing fallback policy is preserved. Paid seat capacity and a scheduled reduction are still enforced by the billing subsystem. Entitlement reconciliation returns a new organization to its saved starter-seat baseline when no paid coverage applies.

| Organization role | Access |
| --- | --- |
| Owner | Organization profile, invitations, administrator roles, members, organization teams, billing and ownership transfer |
| Administrator | Organization profile, member invitations, ordinary member removal and organization team management |
| Member | Organization directory, assigned creative teams and own personal workspace |

Only the owner can invite or promote an organization administrator, remove another administrator or transfer ownership. A global product-administrator role does not grant membership in another customer's organization.

## Invitations and seats

Invitations are bound to an email address, expire after seven days and use a cryptographically random token stored only as a hash. The invited person must sign in or register using the same email address. Invitation creation, renewal, revocation and acceptance lock the organization record while checking membership and capacity.

Active pending invitations reserve seats. Reinviting the same email or renewing an invitation invalidates previous links and keeps one pending reservation. Revoking an invitation releases its reservation. A subscription reduction may leave more reservations than future seats; acceptance checks the current effective capacity again and does not overfill it.

Invitation email is optional. The response always provides a copyable link; an SMTP failure does not discard the invitation or report it as successfully emailed. Public registration continues to follow the installation's registration and email-verification policy.

Creating or joining an organization does not cancel an existing personal payment subscription. Accounts with one must explicitly acknowledge this before changing membership.

## Creative teams

New organizations include a General team. New accepted members join its active default team as editors unless a different valid team role was selected when inviting. Owners or organization administrators can create additional teams, rename them, assign organization members, archive them and restore them.

| Creative role | Access |
| --- | --- |
| Manager | Team settings and membership; publish, review and use shared work |
| Editor | Publish and use shared work |
| Reviewer | Review shared publications |

The team owner remains a manager. Organization members and creative team members are separate roles: becoming an organization administrator does not silently publish a person's files. Shared work is explicitly published through the existing creative editor.

Archived teams keep their records and publications, but the editor denies access while archived. A departed or removed organization member loses access to every organization-linked team. Their shared publications are marked revoked; personal media and publication records remain intact. Their independent creative teams remain unchanged. Team ownership held by a departing member moves to the current organization owner so the organization is not stranded.

Existing independent creative teams remain available in the shared-workspace editor. Organization-linked membership changes are performed from **Organization & team**, where organization boundaries and lifecycle rules are enforced consistently.

## Validation

`tests/workspaces.php` contains database-backed checks for migration repetition, creator setup, organization creation/profile changes, role permissions, email-bound invitation acceptance, renewal/revocation, reserved seats, archived teams, cross-organization access, member removal and personal-subscription acknowledgement.

Run it only from an isolated application copy connected to a separately installed database named `revupix_workspace_test_` followed by eight hexadecimal characters:

```sh
WORKSPACE_TEST_ALLOW=1 php tests/workspaces.php
```

The script refuses a production or generally named database, and its domain fixtures are rolled back. Migration DDL runs before that fixture transaction. Passing the domain script does not replace browser, mail-delivery or payment-provider acceptance tests. The release report states which checks were actually executed in the build environment.
