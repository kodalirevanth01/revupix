'use strict';
// Source contracts only; this does not execute PHP or test any hosting executable.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'bin/diagnose-media.php'), 'utf8');
let checks = 0;
const check = (value, message) => { assert.ok(value, message);checks++; };
check(source.includes("if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }"), 'Private diagnostic cannot be invoked over HTTP');
check(source.includes("$manifestPath = $root.'/BUILD_MANIFEST.json'") && !source.includes("'release' => '202612"), 'Installed package version is read rather than hardcoded');
check(source.includes("require_once $root.'/app/bootstrap.php'") && !/require(?:_once)?[^;]+\/(?:product|operations|suite|worker|install|migrate)[^;]*;/.test(source), 'Only safe CLI bootstrap is loaded; migrations and workers are not invoked');
check(!/\b(?:INSERT\s+INTO|UPDATE\s+[a-z_]+\s+SET|DELETE\s+FROM|ALTER\s+TABLE|DROP\s+TABLE|TRUNCATE|REPLACE\s+INTO)\b/i.test(source), 'No mutating SQL statements appear in diagnostic');
check(!/\b(?:file_put_contents|mkdir|unlink|rename|chmod|copy|touch)\s*\(/.test(source), 'Diagnostic does not create, move, remove or change application files');
check(!source.includes('getMessage(') && !source.includes('print_r(') && !source.includes('var_dump('), 'Raw exception messages or configuration dumps cannot leak through report');
check(source.includes("proc_open([$path, '-version']") && source.includes("['bypass_shell' => true]"), 'Media command uses fixed version-only argv without a shell');
check(source.includes('microtime(true) - $started >= 5') && source.includes('proc_terminate($process, 9)'), 'Process checks have timeout and forced termination fallback');
check(source.includes("'missing_or_not_accessible'") && source.includes("'exists_but_cannot_launch_or_run'"), 'Missing file is distinguished from failure to launch an existing executable');
check(source.includes("'unexpected_program'") && source.includes("$exit === 0 && preg_match("), 'Zero exit alone is not reported as a valid media executable');
check(source.includes("SELECT VERSION()") && source.includes("CAST(JSON_UNQUOTE(JSON_EXTRACT("), 'Database probes read version and portable literal JSON');
check(source.includes("version_compare($versionMatch[1], $minimum, '>=')") && source.includes("'basic_checks_passed'") && source.includes('does not verify the complete application schema'), 'A passing JSON expression is not mistaken for complete database compatibility');
check(source.includes('PHP-FPM/Apache can use another PHP version') && source.includes('does not prove web upload or render success'), 'CLI vs web limitations are explicit');
check(source.includes('token_get_all($source)') && source.includes('T_ENCAPSED_AND_WHITESPACE'), 'Source scan inspects SQL string literals including interpolated queries');
for (const file of ['app/account-allowance.php', 'app/auto-wait.php', 'app/experience.php']) {
  const code = fs.readFileSync(path.join(root, file), 'utf8');
  check(!code.includes('->>') && code.includes('JSON_UNQUOTE(JSON_EXTRACT('), file + ' retains portable extraction');
}
console.log(`PASS ${checks} media diagnostic source contracts (no PHP/database/process execution).`);
