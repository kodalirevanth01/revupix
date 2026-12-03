<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../app/initial-owner.php';
// Read JSON from stdin so the password does not enter a shell command or process list.
$data=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
if(!is_array($data))throw new RuntimeException('Provide name, email and password as JSON on standard input.');
create_initial_owner($data);
echo "Initial administrator created. Sign in using the configured website URL.\n";
