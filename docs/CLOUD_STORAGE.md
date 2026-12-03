# Owner-managed AWS S3 and Google Cloud Storage

## What the application implements

The SaaS owner can save encrypted AWS S3 or Google Cloud Storage credentials, test a private bucket, activate a storage profile, queue existing media, inspect transfer status and retry failures. Personal and organization users receive account-scoped status without credentials, bucket names or object keys. Organizations do not receive access to another member’s private media merely because they share a subscription.

The application copies original uploads and finished outputs from both the cleanup and branding engines into the selected bucket. A separate cloud worker processes a database queue and discovers files created through existing upload/import/render paths. Local files remain available to FFmpeg and existing download routes. When an authorized file request finds a missing local copy, the application can restore the matching cloud version, check its size and SHA-256 digest, and publish the local cache file atomically.

This release implements cloud **mirroring and restoration**. It does not evict local working files automatically, mount a bucket as a filesystem, upload directly from the browser, or implement resumable/multipart provider uploads. A transfer supports 1 byte through 5 GiB and retries the whole file after an interrupted transfer. Large transfers run outside the media supervisor so their network wait does not stop its heartbeat.

No bucket is made public, and no public download link is generated. Requests use authenticated provider APIs over HTTPS. AWS requests use Signature Version 4; Google requests use an RS256 service-account assertion exchanged at the fixed Google OAuth token endpoint. Credentials are encrypted using the installation’s existing AES-256-GCM application key.

## AWS S3 setup

1. Create or select a general-purpose S3 bucket. Record its exact region. Access points, directory buckets, custom S3-compatible endpoints and arbitrary URLs are outside this adapter’s scope.
2. Enable all four bucket-level **Block Public Access** controls. Remove any public bucket policy. The application verifies the bucket controls and the policy status before enabling transfers, and periodically rechecks them before uploads.
3. Give the application identity the bucket permissions `s3:GetBucketPublicAccessBlock`, `s3:GetBucketPolicyStatus` and `s3:ListBucket`. The last permission lets object existence checks distinguish missing objects from access denial.
4. Limit object permissions to the selected prefix: `s3:PutObject`, `s3:GetObject`, `s3:GetObjectVersion`, `s3:DeleteObject` and `s3:DeleteObjectVersion`. For a prefix of `revupix`, the object resource is `arn:aws:s3:::YOUR_BUCKET/revupix/*`. Use the appropriate partition ARN for noncommercial partitions.
5. In the owner console, enter the bucket name, region, prefix, access key ID and secret. Temporary AWS credentials also require their session token. Renew temporary credentials before they expire. A new keypair clears the previous session token unless a replacement token is supplied.
6. Save the profile, run its connection test, then activate it. The test verifies privacy and performs a small write/read/checksum/delete roundtrip.

If the bucket enforces a customer-managed KMS key, the identity and key policy must also permit the corresponding encryption/decryption operations. This adapter does not create IAM policies, change bucket policies or weaken an existing encryption policy.

## Google Cloud Storage setup

1. Create or select a bucket with **uniform bucket-level access** enabled and **public access prevention explicitly set to enforced**. An inherited setting alone is insufficient for this adapter’s local verification because it cannot prove the ancestor policy from bucket metadata.
2. Create a service account with permission to read the bucket’s metadata and create, read and delete objects: `storage.buckets.get`, `storage.objects.create`, `storage.objects.get` and `storage.objects.delete`. Restrict its IAM binding to the selected bucket. Avoid granting broad project-owner privileges.
3. Create a JSON key for that service account using your organization’s permitted key-management process. In the owner console, paste the complete service-account JSON, the bucket name and a prefix. The JSON must contain a valid RSA private key of at least 2048 bits. The backend ignores JSON-provided endpoint URLs and uses only its fixed Google endpoints.
4. Save, test, and activate the profile. The test verifies the two privacy controls and performs the same private write/read/checksum/delete roundtrip.

The OAuth request uses the storage read/write scope, without delegated-user impersonation or a general cloud-platform scope. Bucket IAM still determines the actual permissions. Uploaded files use provider checksum validation; restored files must also match the locally recorded SHA-256 digest.

## Account isolation and file lifecycle

Every object is assigned a server-generated key under `PREFIX/accounts/MAIN_USER_ID/ENGINE/RESOURCE/VARIANT/RANDOM_ID`. Clients do not choose object keys or remote URLs. The local database maps the object to its owning main account and source version. Cleanup media resolves through the batch owner; embedded branding media resolves through the `suite_accounts` mapping.

All restoration/download helpers recheck the current resource owner, active account, completion status, retention state, trash state and source version. They repeat the relevant checks after a remote download and before exposing the restored local file. An expired, deleted or trashed resource is therefore inaccessible even if its cloud deletion has not yet completed.

The worker checks object lifecycles in bounded passes. Removed, expired, trashed or superseded sources enter a remote-deletion queue. Failed deletions remain visible as `delete_failed` and can be retried by the owner. Account suspension blocks access but does not delete a retained account’s files. Object rows intentionally have no cascading user foreign key, so account removal cannot erase the information needed to remove its remote objects.

Conditional writes use immutable object keys to avoid creating another object version after a network retry. The returned S3 version ID or GCS generation is retained for reads and deletion. Provider-side retention locks, soft-delete windows, immutable policies or revoked delete permissions can still delay physical erasure. Configure bucket retention according to the service’s actual policy; the application does not override provider retention controls.

Changing the active provider preserves old profiles so existing objects remain readable and deletable. An existing profile’s provider, bucket, region and prefix are immutable; create a new profile to change them. Credentials can be rotated within the original profile, and changed credentials must pass a new test. Disabling a profile prevents new upload processing but preserves the credentials needed for historical reads and deletion.

## Integration and API contracts

Owner routes are handled through `cloud_storage_admin_action($action, $user, $data)`. The controller must enforce its normal session authentication, POST/CSRF rules and current-password confirmation for mutations. The library independently requires an active database user with both `role=admin` and `is_owner=1`.

| Action | Input | Behavior |
|---|---|---|
| `admin.saas.cloud.state` / `jobs` | Read-only | Redacted profiles, selected provider, queue totals and recent status. |
| `admin.saas.cloud.save` | `id` for edits; `provider`, `name`, `bucket`, `region`, `prefix`, `enabled`, provider credential fields | Saves encrypted credentials. Blank unchanged credential fields preserve the existing keys. Returns `profile_id` and `needs_test`. |
| `admin.saas.cloud.test` | `id` | Checks private bucket configuration and real write/read/delete behavior. |
| `admin.saas.cloud.activate` | `id`; `0` means local mode | Selects a verified enabled profile, or stops new cloud transfers. |
| `admin.saas.cloud.sync` | Optional `limit`, 4–200 | Queues a bounded pass of existing source and output files. The worker continues discovery. |
| `admin.saas.cloud.retry` | Object `id`, or `0` for all failed transfers | Resets failed upload/deletion attempts. |

AWS credential fields are `aws_access_key_id`, `aws_secret_access_key` and `aws_session_token`. Google’s field is `gcs_service_account_json`. Never prefill these fields with stored secrets. Save success is separate from a successful provider test or activation.

Useful server interfaces:

```php
require_once __DIR__.'/cloud-storage.php';

cloud_storage_enqueue_source($mainUserId, 'cleanup', $mediaId, 'source');
cloud_storage_enqueue_source($mainUserId, 'cleanup', $mediaId, 'output');
cloud_storage_enqueue_source($mainUserId, 'brand', $brandAssetId, 'source');
cloud_storage_enqueue_source($mainUserId, 'brand', $brandJobId, 'output');

cloud_storage_scan(50);       // Bounded discovery of new/changed local files.
cloud_storage_tick(2);        // Transfer/deletion worker; performs lifecycle checks.
cloud_storage_forget_source($mainUserId, 'cleanup', $mediaId);

$path = cloud_storage_restore($mainUserId, 'cleanup', $mediaId, 'output');
$status = cloud_storage_user_state($mainUserId);
```

The embedded editor can load this file directly after its own bootstrap. `cloud_storage_main_user_id($brandUserId)` resolves the main identity; a separate native PDO connection avoids the editor’s table-rewriting adapter. An authorized private-review/share route must first verify its existing permission and then pass the source owner’s main ID. Never take that owner ID from an untrusted client parameter.

`cloud_storage_download($mainUserId, $objectId)` returns a **server-only** `{path, mime, name}` descriptor after authorization. A file endpoint can stream it using its usual range/download implementation. Do not return its local path in JSON.

## Migration, backups and deployment

The additive migration is `bin/migrate-cloud-storage.php`. It creates `cloud_storage_profiles` and `cloud_storage_objects`, then records `cloud_storage_schema_version=1`. Existing uploads, keys and configuration are preserved. New installations and upgrades must include this schema before cloud configuration can be used.

Back up both cloud tables together with the original `config/app.key`. An encrypted profile cannot be recovered without the matching key. Do not delete historical profile rows while their objects exist.

New application backups use format 9. An active cloud catalog requires a media-inclusive restore; a metadata-only backup cannot restore this connected state. A restore that would discard a current nondeleted object record or change its immutable storage identity is refused before destructive work. Current compatible credentials are retained and re-encrypted for the backup key, while historical ready objects become queued verification work.

After restore, all profiles are disabled, their verification is cleared, and cloud discovery/transfers/deletion/restoration remain held. The owner must enable, test and explicitly activate the intended connection to resume. This prevents an old snapshot from immediately acting on production objects. Older pre-SaaS backups should be restored into the matching earlier application and then upgraded; validate recovery on isolated resources.

Backup and restore operations coordinate with cloud mutations using `cloud_storage_lock_name()`. Acquire `GET_LOCK(name,5)` on the main database connection, refuse the operation if the lock is unavailable, and release it in `finally`. The library uses the same lock for transfers, discovery, enqueueing, owner changes and restoration. It skips background work while `storage/maintenance` exists. A concurrent transfer can therefore postpone a backup; it cannot race a key/database replacement.

Run the dedicated cloud worker under the same supported process manager as the media supervisor. Required PHP extensions include PDO MySQL, OpenSSL and cURL. Outbound HTTPS and DNS must reach the selected regional S3 endpoint, `storage.googleapis.com`, and `oauth2.googleapis.com`. Requests disable redirects and ambient proxies and pin a resolved public IP for each connection. The host needs enough local disk for FFmpeg working copies and temporary restored downloads.

## Validation status and host acceptance

`tests/cloud-storage-source.cjs` is an executable Node source-contract check. `tests/cloud-storage.php` contains pure PHP/OpenSSL tests with AWS-published signature vectors, RSA assertion verification, endpoint/credential validation, random tenant keys and redaction checks. `tests/cloud-storage-integration.php` contains database-domain checks for ownership, idempotent enqueueing, suspended accounts, retention, embedded-brand isolation, deletion retries and backup coordination. The integration suite requires `CLOUD_STORAGE_TEST_ALLOW=1` and a separately installed database named `revupix_cloud_test_<8 hexadecimal characters>`; fixture data is rolled back, while its additive migration runs before the fixture transaction.

PHP, MySQL and real provider credentials were unavailable in the preparation environment. PHP tests, database tests and real cloud transfers are supplied for host validation and are not claimed as executed here. Before activation for customers, run the provider connection test, upload one file through each engine, confirm the private remote copies, remove only a staging copy’s local cache and verify restoration, attempt cross-account access, then test retention/trash deletion and credential rotation. Validate both S3 and GCS separately if both will be offered.

## Official protocol references

- [AWS Signature Version 4 canonical requests and published test vectors](https://docs.aws.amazon.com/AmazonS3/latest/developerguide/sig-v4-header-based-auth.html)
- [AWS bucket public-access-block API](https://docs.aws.amazon.com/AmazonS3/latest/API/API_GetPublicAccessBlock.html)
- [AWS bucket policy status API](https://docs.aws.amazon.com/AmazonS3/latest/API/API_GetBucketPolicyStatus.html)
- [AWS PutObject and conditional/checksum headers](https://docs.aws.amazon.com/AmazonS3/latest/API/API_PutObject.html)
- [Google service-account OAuth assertions](https://developers.google.com/identity/protocols/oauth2/service-account)
- [Google Cloud Storage OAuth scopes](https://cloud.google.com/storage/docs/oauth-scopes)
- [Google Cloud Storage object upload API](https://cloud.google.com/storage/docs/json_api/v1/objects/insert)
- [Google Cloud Storage object download API](https://cloud.google.com/storage/docs/json_api/v1/objects/get)
- [Google Cloud Storage checksum validation](https://cloud.google.com/storage/docs/data-validation)
- [Google Cloud Storage public access prevention](https://cloud.google.com/storage/docs/public-access-prevention)
