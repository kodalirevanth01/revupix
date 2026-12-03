<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli'&&!defined('REVUPIX_INTERNAL_MIGRATIONS')) { http_response_code(404);exit; }
require_once __DIR__.'/../app/product.php';
require_once __DIR__.'/../app/schema-indexes.php';
// Run after the workspace/SaaS/cloud column and table migrations. Hosted setup
// holds the installation and maintenance locks around this additive repair.
schema_repair_stage_indexes(db());
if (function_exists('workspaces_schema_ready')) workspaces_schema_ready(true);
if (function_exists('saas_schema_ready')) saas_schema_ready(true);
if (function_exists('cloud_storage_ready')) cloud_storage_ready(true);
echo "Workspace, SaaS and cloud indexes match this release. Existing records preserved.\n";
